<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use Nette\SmartObject;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Ir\CallableCreation;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionClass;
use function array_shift;
use function assert;

/**
 * nette/utils' SmartObject events: `$this->onChange(...$args)` runs every handler the public `$onChange` property
 * holds; the handlers the class's own first-party bodies append are known, others are handed only the arguments.
 */
final class SmartObjectEvents
{

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	/** @var list<EventHandlerSource> */
	private array $sources;

	/** @var array<string, list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}>> */
	private array $handlers = [];

	/** @var array<string, array<string, list<array{string, int, string, string}>>> */
	private array $appendingBodies = [];

	/** @var array<string, list<string>> */
	private array $files = [];

	/** @var array<string, bool> */
	private array $complete = [];

	/** @var array<string, string> */
	private array $values = [];

	/**
	 * @param list<EventHandlerSource> $sources
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		VendorBoundary $boundary,
		array $sources = []
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
		$this->sources = $sources;
	}

	/**
	 * The handlers are the summaries' nodes, so forgotten with them.
	 */
	public function release(): void
	{
		$this->handlers = [];
	}

	public function isEvent(ClassReflection $class, string $name): bool
	{
		return self::isEventOf($class->getNativeReflection(), $name);
	}

	/**
	 * A public non-static property named `on` and an uppercase letter, of a class using the trait and declaring no
	 * method of the name (ObjectHelpers::hasProperty()).
	 *
	 * @param ReflectionClass<covariant object> $class
	 */
	public static function isEventOf(ReflectionClass $class, string $name): bool
	{
		if ($name < 'onA' || $name >= 'on_' || $class->hasMethod($name) || !$class->hasProperty($name)) {
			return false;
		}

		$property = $class->getProperty($name);

		return $property->isPublic() && !$property->isStatic() && self::usesSmartObject($class);
	}

	public function declaresFirstPartyEvents(ClassReflection $class): bool
	{
		foreach ($class->getNativeReflection()->getProperties() as $property) {
			$file = $property->getDeclaringClass()->getFileName();
			if (
				$file !== false
				&& $this->boundary->isFirstParty($file)
				&& $this->isEvent($class, $property->getName())
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}>
	 */
	public function handlers(ClassReflection $class, string $name): array
	{
		$key = $class->getName() . '::' . $name;
		if (isset($this->handlers[$key])) {
			return $this->handlers[$key];
		}

		$found = [];
		foreach ($this->appendingBodies($class)[$name] ?? [] as [$file, $line, $method, $declaring]) {
			$node = $this->summaries->methodNode($file, $line, $method, $declaring);
			assert($node !== null && $node->stmts !== null);
			$frame = new Frame(
				$class,
				$this->reflectionProvider->getClass($declaring),
				$method,
				$file,
				Frame::bodyKey($file, $node),
				$node,
			);
			foreach ((new NodeFinder())->find(
				$node->stmts,
				static fn (Node $candidate): bool => self::appendedEvent($candidate) === $name,
			) as $append) {
				if ($append instanceof Assign && CallableCreation::creates($append->expr)) {
					$found[] = [$append->expr, $frame];
				}
			}
		}

		$files = [];
		$complete = true;
		foreach ($this->sources as $source) {
			$appended = $source->appendedHandlers($class, $name);
			$complete = $complete && $appended->isComplete();
			foreach ($appended->getHandlers() as $handler) {
				$found[] = $handler;
			}

			foreach ($appended->getFiles() as $file) {
				$files[] = $file;
			}
		}

		$this->files[$key] = $files;
		$this->complete[$key] = $complete;

		return $this->handlers[$key] = $found;
	}

	/**
	 * The files the handlers of an event the sources answer were read from.
	 *
	 * @return list<string>
	 */
	public function handlerFiles(ClassReflection $class, string $name): array
	{
		$this->handlers($class, $name);

		return $this->files[$class->getName() . '::' . $name] ?? [];
	}

	/**
	 * Whether the sources read every handler other classes append to the event.
	 */
	public function readsEveryHandler(ClassReflection $class, string $name): bool
	{
		$this->handlers($class, $name);

		return $this->complete[$class->getName() . '::' . $name] ?? true;
	}

	/**
	 * @return list<array{string, string, string}>
	 */
	public function handlerValues(ClassReflection $class, string $name): array
	{
		if ($this->sources === []) {
			return [];
		}

		$key = EventHandlerValues::key($class->getName(), $name);

		return [[
			EventHandlerValues::class,
			$key,
			$this->values[$key] ??= EventHandlerValues::of($this->sources, $class->getName(), $name),
		]];
	}

	/**
	 * The first-party methods of the class appending to a property of $this, by the property.
	 *
	 * @return array<string, list<array{string, int, string, string}>>
	 */
	private function appendingBodies(ClassReflection $class): array
	{
		$key = $class->getName();
		if (isset($this->appendingBodies[$key])) {
			return $this->appendingBodies[$key];
		}

		$bodies = [];
		foreach (WrittenMethods::in(
			$class->getNativeReflection(),
			[$this->boundary, 'isFirstParty'],
		) as $method) {
			$file = $method->getFileName();
			$line = $method->getStartLine();
			if ($file === false || $line === false) {
				continue; // @codeCoverageIgnore a method written in a file has both
			}

			$declaring = $method->getDeclaringClass()->getName();
			if (!$this->reflectionProvider->hasClass($declaring)) {
				continue; // @codeCoverageIgnore the reflection provider gave a class extending or being it
			}

			$node = $this->summaries->methodNode($file, $line, $method->getName(), $declaring);
			$events = [];
			(new NodeFinder())->find(
				$node === null ? [] : $node->stmts ?? [],
				static function (Node $candidate) use (&$events): bool {
					$event = self::appendedEvent($candidate);
					if ($event !== null) {
						$events[$event] = true;
					}

					return false;
				},
			);
			foreach ($events as $event => $_) {
				$bodies[$event][] = [$file, $line, $method->getName(), $declaring];
			}
		}

		return $this->appendingBodies[$key] = $bodies;
	}

	private static function appendedEvent(Node $node): ?string
	{
		return $node instanceof Assign
			&& $node->var instanceof ArrayDimFetch
			&& $node->var->dim === null
			&& $node->var->var instanceof PropertyFetch
			&& $node->var->var->var instanceof Variable
			&& $node->var->var->var->name === 'this'
			&& $node->var->var->name instanceof Identifier
			? $node->var->var->name->toString()
			: null;
	}

	/**
	 * @param ReflectionClass<covariant object> $class
	 */
	private static function usesSmartObject(ReflectionClass $class): bool
	{
		for ($current = $class; $current !== false; $current = $current->getParentClass()) {
			$traits = $current->getTraits();
			while ($traits !== []) {
				$trait = array_shift($traits);
				if ($trait->getName() === SmartObject::class) {
					return true;
				}

				foreach ($trait->getTraits() as $nested) {
					$traits[] = $nested;
				}
			}
		}

		return false;
	}

}
