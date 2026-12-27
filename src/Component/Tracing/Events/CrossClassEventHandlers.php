<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Support\AiLog;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\NetteTracing\AppendedHandlers;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Ir\CallableCreation;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_pop;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function serialize;
use function sha1;
use function sort;
use function strtolower;

/**
 * Handlers first-party code of any class appends to an event of an object of another class, for the class or one
 * related to it: every append whose object may be of the class runs at every fire, as an arm the event may skip.
 */
final class CrossClassEventHandlers implements EventHandlerSource
{

	private EventAppendIndex $index;

	private ComponentChildren $children;

	private MethodSummaries $summaries;

	private ReflectionProvider $reflectionProvider;

	private ResolvedAppendStore $store;

	/** @var array<string, array<string, true>> */
	private array $supertypes = [];

	public function __construct(
		EventAppendIndex $index,
		ComponentChildren $children,
		MethodSummaries $summaries,
		ReflectionProvider $reflectionProvider,
		ResolvedAppendStore $store
	)
	{
		$this->store = $store;
		$this->index = $index;
		$this->children = $children;
		$this->summaries = $summaries;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function appendedHandlers(ClassReflection $class, string $event): AppendedHandlers
	{
		$handlers = [];
		$files = [];
		$complete = true;
		foreach (AiLog::skips('handlers') ? [] : $this->index->appendsOf($event) as $append) {
			$resolved = $this->resolved($append);
			if (!$resolved->mayBe($class->getName(), $this->supertypesOf($class->getName()))) {
				continue;
			}

			foreach ([$append->getFile(), ...$resolved->getReadFiles()] as $file) {
				if (!in_array($file, $files, true)) {
					$files[] = $file;
				}
			}

			$handler = $this->handler($append);
			if ($handler === null) {
				$complete = false;
			} else {
				$handlers[] = $handler;
			}
		}

		AiLog::log('fire', ['class' => $class->getName(), 'event' => $event, 'handlers' => count($handlers), 'complete' => $complete]);

		return new AppendedHandlers($handlers, $files, $complete);
	}

	public function handlersValue(string $className, string $event): string
	{
		$matched = [];
		foreach (AiLog::skips('handlers') ? [] : $this->index->appendsOf($event) as $append) {
			if ($this->resolved($append)->mayBe($className, $this->supertypesOf($className))) {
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
	 * The firing class's own name and supertypes, lower case, kept across runs like the appends' classes.
	 *
	 * @return array<string, true>
	 */
	private function supertypesOf(string $className): array
	{
		if (isset($this->supertypes[$className])) {
			return $this->supertypes[$className];
		}

		$resolved = $this->store->remember(
			"\0" . $className,
			fn (): ResolvedAppend => $this->resolveClass($className),
		);
		$supertypes = [];
		foreach ($resolved->getKin($className) ?? [] as $name) {
			$supertypes[$name] = true;
		}

		return $this->supertypes[$className] = $supertypes;
	}

	private function resolveClass(string $className): ResolvedAppend
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return new ResolvedAppend([$className], [], [$className => null], [], [$className]);
		}

		$class = $this->reflectionProvider->getClass($className);
		$files = [];
		$this->declarationFiles($class, $files);
		$dependencies = [];
		foreach ($files as $file => $_) {
			$dependencies[] = $file;
		}

		sort($dependencies);

		return new ResolvedAppend([$className], [], [$className => self::kin($class)], $dependencies, []);
	}

	/**
	 * @return array{0: Expr, 1: Frame, 2: array<string, array<string, true>>}|null
	 */
	private function handler(EventAppend $append): ?array
	{
		if (!$this->reflectionProvider->hasClass($append->getClass())) {
			return null; // @codeCoverageIgnore an append's class is declared in an analysed file
		}

		$method = $this->summaries->methodNode(
			$append->getFile(),
			$append->getLine(),
			$append->getMethod(),
			$append->getClass(),
		);
		if ($method === null || $method->stmts === null) {
			return null; // @codeCoverageIgnore an append is extracted from the statements of this method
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
			Frame::bodyKey($append->getFile(), $method),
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

	/**
	 * The classes the object appended to may be of, and the files that answer was read from, kept across runs.
	 */
	private function resolved(EventAppend $append): ResolvedAppend
	{
		return $this->store->remember(
			$append->getClass() . "\0" . serialize($append->getOrigins()),
			fn (): ResolvedAppend => $this->resolve($append),
		);
	}

	private function resolve(EventAppend $append): ResolvedAppend
	{
		$classes = [];
		$read = [];
		$reflected = [];
		$absent = [];
		if ($this->reflectionProvider->hasClass($append->getClass())) {
			$owner = $this->reflectionProvider->getClass($append->getClass());
			$reflected[] = $owner;
			foreach ($append->getOrigins() as $origin) {
				foreach ($this->originClasses($origin, $owner, $read, $reflected, $absent) as $name) {
					if (!in_array($name, $classes, true)) {
						$classes[] = $name;
					}
				}
			}
		} else {
			$absent[] = $append->getClass();
		}

		$kin = [];
		foreach ($classes as $name) {
			if (!$this->reflectionProvider->hasClass($name)) {
				$kin[$name] = null;
				$absent[] = $name;

				continue;
			}

			$class = $this->reflectionProvider->getClass($name);
			$reflected[] = $class;
			$kin[$name] = self::kin($class);
		}

		$dependencies = [];
		foreach ($read as $file) {
			$dependencies[$file] = true;
		}

		foreach ($reflected as $class) {
			$this->declarationFiles($class, $dependencies);
		}

		$files = [];
		foreach ($dependencies as $file => $_) {
			$files[] = $file;
		}

		sort($files);

		return new ResolvedAppend($classes, $read, $kin, $files, array_values(array_unique($absent)));
	}

	/**
	 * The files declaring the class, its ancestors and traits, and the classes they import PHPDoc types from.
	 *
	 * @param array<string, true> $files
	 */
	private function declarationFiles(ClassReflection $class, array &$files): void
	{
		$todo = [$class];
		$seen = [];
		while ($todo !== []) {
			$next = array_pop($todo);
			foreach ($next->getAncestors() as $name => $ancestor) {
				if (isset($seen[$name])) {
					continue;
				}

				$seen[$name] = true;
				$file = $ancestor->getFileName();
				if ($file !== null) {
					$files[$file] = true;
				}

				$phpDoc = $ancestor->getResolvedPhpDoc();
				foreach ($phpDoc === null ? [] : $phpDoc->getTypeAliasImportTags() as $import) {
					if ($this->reflectionProvider->hasClass($import->getImportedFrom())) {
						$todo[] = $this->reflectionProvider->getClass($import->getImportedFrom());
					}
				}
			}
		}
	}

	/**
	 * The class's own name, parents and interfaces, lower case, as a subclass check reads them.
	 *
	 * @return list<string>
	 */
	private static function kin(ClassReflection $class): array
	{
		$kin = [strtolower($class->getName())];
		foreach ($class->getParentClassesNames() as $name) {
			$kin[] = strtolower($name);
		}

		foreach ($class->getNativeReflection()->getInterfaceNames() as $name) {
			$kin[] = strtolower($name);
		}

		return $kin;
	}

	/**
	 * @param list<string> $origin
	 * @param list<string> $read
	 * @param list<ClassReflection> $reflected
	 * @param list<string> $absent
	 * @return list<string>
	 */
	private function originClasses(
		array $origin,
		ClassReflection $owner,
		array &$read,
		array &$reflected,
		array &$absent
	): array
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
				return $this->returnedBy($origin[1], $origin[2], $reflected, $absent);
			case 'call':
				$names = [];
				foreach ($this->originClasses(
					array_slice($origin, 2),
					$owner,
					$read,
					$reflected,
					$absent,
				) as $receiver) {
					foreach ($this->returnedBy($receiver, $origin[1], $reflected, $absent) as $name) {
						$names[] = $name;
					}
				}

				return $names;
			default:
				return []; // @codeCoverageIgnore the extractor makes no other origin
		}
	}

	/**
	 * @param list<ClassReflection> $reflected
	 * @param list<string> $absent
	 * @return list<string>
	 */
	private function returnedBy(string $className, string $method, array &$reflected, array &$absent): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			$absent[] = $className;

			return [];
		}

		$class = $this->reflectionProvider->getClass($className);
		$reflected[] = $class;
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
