<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\NetteTracing\AppendedHandlers;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Ir\CallableCreation;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_slice;
use function in_array;
use function serialize;
use function sha1;

// Handlers first-party code of any class appends to an event of an object of another class (EventAppendIndex), for
// the class or one related to it: every append whose object may be of the class runs at every fire, each as an arm
// the event may skip, a never-called appending method included (ruling 2026-11-22). The handler runs in the frame of
// the appending method, foreign: its `$this` is an object of the appending class the trace does not follow, and the
// variable holding the object appended to holds the firing object. The appending files, and those the classes of the
// object were read from, join the read set.
final class CrossClassEventHandlers implements EventHandlerSource
{

	private EventAppendIndex $index;

	private ComponentChildren $children;

	private MethodSummaries $summaries;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{list<string>, list<string>}> */
	private array $classes = [];

	public function __construct(
		EventAppendIndex $index,
		ComponentChildren $children,
		MethodSummaries $summaries,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->index = $index;
		$this->children = $children;
		$this->summaries = $summaries;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function appendedHandlers(ClassReflection $class, string $event): AppendedHandlers
	{
		$handlers = [];
		$files = [];
		foreach ($this->index->appendsOf($event) as $append) {
			[$classes, $read] = $this->classesOf($append);
			if (!$this->mayBe($classes, $class)) {
				continue;
			}

			foreach ([$append->getFile(), ...$read] as $file) {
				if (!in_array($file, $files, true)) {
					$files[] = $file;
				}
			}

			$handler = $this->handler($append);
			if ($handler !== null) {
				$handlers[] = $handler;
			}
		}

		return new AppendedHandlers($handlers, $files);
	}

	public function handlersValue(ClassReflection $class, string $event): string
	{
		$matched = [];
		foreach ($this->index->appendsOf($event) as $append) {
			if ($this->mayBe($this->classesOf($append)[0], $class)) {
				$matched[] = [
					$append->getFile(),
					$append->getClass(),
					$append->getMethod(),
					$append->getLine(),
					$append->getHandler(),
					$append->getVariable(),
				];
			}
		}

		return sha1(serialize($matched));
	}

	/**
	 * @param list<string> $classes
	 */
	private function mayBe(array $classes, ClassReflection $class): bool
	{
		foreach ($classes as $name) {
			if (
				$class->is($name)
				|| ($this->reflectionProvider->hasClass($name)
					&& $this->reflectionProvider->getClass($name)->is($class->getName()))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{0: Expr, 1: Frame, 2: array<string, array<string, true>>}|null
	 */
	private function handler(EventAppend $append): ?array
	{
		if (!$this->reflectionProvider->hasClass($append->getClass())) {
			return null;
		}

		$method = $this->summaries->methodNode($append->getFile(), $append->getLine(), $append->getMethod());
		if ($method === null || $method->stmts === null) {
			return null;
		}

		$position = $append->getHandler();
		$handler = (new NodeFinder())->findFirst(
			$method->stmts,
			static fn (Node $node): bool => $node instanceof Expr
				&& $node->getStartFilePos() === $position
				&& CallableCreation::creates($node),
		);
		if (!$handler instanceof Expr) {
			return null;
		}

		$appending = $this->reflectionProvider->getClass($append->getClass());
		$frame = new Frame(
			$appending,
			$appending,
			$append->getMethod(),
			$append->getFile(),
			$append->getFile() . ':' . $append->getLine(),
			$method,
			null,
			null,
			null,
			true,
		);
		$held = [ValueId::THIS => []];
		if ($append->getVariable() !== null) {
			$held[$append->getVariable()] = [ValueId::ENTRY => true];
		}

		return [$handler, $frame, $held];
	}

	// The classes the object appended to may be of, and the files that answer was read from.

	/**
	 * @return array{list<string>, list<string>}
	 */
	private function classesOf(EventAppend $append): array
	{
		$key = $append->getFile() . "\0" . $append->getLine() . "\0" . $append->getHandler();
		if (isset($this->classes[$key])) {
			return $this->classes[$key];
		}

		$classes = [];
		$read = [];
		if ($this->reflectionProvider->hasClass($append->getClass())) {
			$owner = $this->reflectionProvider->getClass($append->getClass());
			foreach ($append->getOrigins() as $origin) {
				foreach ($this->originClasses($origin, $owner, $read) as $name) {
					if (!in_array($name, $classes, true)) {
						$classes[] = $name;
					}
				}
			}
		}

		return $this->classes[$key] = [$classes, $read];
	}

	/**
	 * @param list<string> $origin
	 * @param list<string> $read
	 * @return list<string>
	 */
	private function originClasses(array $origin, ClassReflection $owner, array &$read): array
	{
		switch ($origin[0] ?? '') {
			case 'new':
			case 'type':
				return [$origin[1]];
			case 'this':
				return [$owner->getName()];
			case 'child':
				$answer = $this->children->childOf($owner->getName(), $origin[1]);
				if ($answer === null) {
					return [];
				}

				foreach ($answer->getReadFiles() as $file) {
					$read[] = $file;
				}

				return $answer->getClasses();
			case 'property':
				return $owner->hasInstanceProperty($origin[1])
					? self::classNames(
						$owner->getInstanceProperty($origin[1], new OutOfClassScope())->getReadableType(),
					)
					: [];
			case 'static':
				return $this->reflectionProvider->hasClass($origin[1])
					? $this->returned($this->reflectionProvider->getClass($origin[1]), $origin[2])
					: [];
			case 'call':
				$names = [];
				foreach ($this->originClasses(array_slice($origin, 2), $owner, $read) as $receiver) {
					if (!$this->reflectionProvider->hasClass($receiver)) {
						continue;
					}

					foreach ($this->returned($this->reflectionProvider->getClass($receiver), $origin[1]) as $name) {
						$names[] = $name;
					}
				}

				return $names;
			default:
				return [];
		}
	}

	/**
	 * @return list<string>
	 */
	private function returned(ClassReflection $class, string $method): array
	{
		if (!$class->hasMethod($method)) {
			return [];
		}

		$type = $class->getMethod($method, new OutOfClassScope())->getVariants()[0]->getReturnType();

		return $type instanceof StaticType ? [$class->getName()] : self::classNames($type);
	}

	/**
	 * @return list<string>
	 */
	private static function classNames(Type $type): array
	{
		return TypeCombinator::removeNull($type)->getObjectClassNames();
	}

}
