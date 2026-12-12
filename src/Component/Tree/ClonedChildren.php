<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Tracing\AttachmentTrace;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function array_unique;
use function array_values;
use function in_array;
use function sprintf;
use function strlen;
use function strncmp;
use function strtolower;
use function usort;

/**
 * @phpstan-type RemovalSite array{string, Removal}
 * @phpstan-import-type Described from ComponentRemovals
 * @phpstan-import-type Removal from ComponentRemovals
 */
// What a clone copies of the children attached to the object it clones: as the component trace of the method or
// function holding it answers before the clone's statement runs, or as the construction of the final class the value
// is of answers; the files read declared to the scope. And, at the end of the run, which collected removals may detach
// what the construction attached (ComponentRemovalCollector).
final class ClonedChildren
{

	// The component model's own API (the detaching methods themselves) and nette/application's classes, none of which
	// detaches a child unless called to (nette/component-model 3.0 to 4.0, nette/application 3.1 to 3.3).
	private const NOT_DETACHING = ['Nette\\ComponentModel\\', 'Nette\\Application\\'];

	private AttachmentTracer $tracer;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{bool, list<string>}> */
	private array $detaching = [];

	public function __construct(AttachmentTracer $tracer, ReflectionProvider $reflectionProvider)
	{
		$this->tracer = $tracer;
		$this->reflectionProvider = $reflectionProvider;
	}

	// The classes of the forms containers attached to every object the clone copies, as children or under children, on
	// every path reaching it (added, assigned or created through a factory before it), and the classes of the children
	// between; null where a path may copy none, or inside a closure.

	/**
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	public function formsAt(Expr $clone, Scope $scope): ?array
	{
		$trace = $this->tracer->traceAt($scope);
		if ($trace === null) {
			return null;
		}

		$this->depend($trace->getReadFiles(), $scope);

		return $trace->formsClonedAt($clone);
	}

	// Whether the trace of the body holding the clone of a value it holds proves no path reaches it: no path did, and it
	// lies in an arm every path the trace handed was refused on (AttachmentTrace::isRefused()).
	public function refusedAt(Expr $clone, Expr $cloned, Scope $scope): bool
	{
		$trace = AttachmentTrace::holdsValueOf($cloned) ? $this->tracer->traceAt($scope) : null;
		if ($trace === null) {
			return false;
		}

		$this->depend($trace->getReadFiles(), $scope);

		return !$trace->reachesClone($clone) && $trace->isRefused($clone);
	}

	// The classes of the forms containers the construction of each class attaches on every path, as children or under
	// children, and of the children between, where each class is constructed as written (final; in a closed project
	// one nothing extends, or each of the concrete subclasses running its constructor, AttachmentTracer::
	// constructedClasses()), the construction neither runs the clone nor lets the object escape, and no code of the
	// class's hierarchy or of a child's between detaches a child or may detach one; null otherwise. Other code detaching
	// one is not looked for (the narrow proof, design-rulings.md).

	/**
	 * @param non-empty-list<string> $classes
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	public function formsConstructed(array $classes, Expr $clone, Scope $scope): ?array
	{
		$forms = [];
		$between = [];
		$files = [];
		$exact = [];
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$constructed = $this->tracer->constructedClasses($this->reflectionProvider->getClass($class), $scope);
			if ($constructed === null) {
				return null;
			}

			foreach ($constructed as $reflection) {
				$exact[$reflection->getName()] = $reflection;
			}
		}

		foreach ($exact as $reflection) {
			$class = $reflection->getName();
			$construction = $this->tracer->construction($reflection, $scope);
			$files = [...$files, ...$construction->getReadFiles()];
			$constructed = $construction->getForms();
			if (
				$constructed === null
				|| $construction->hasEscaped()
				|| $construction->reaches($scope->getFile(), $clone->getStartFilePos())
			) {
				$this->depend($files, $scope);

				return null;
			}

			foreach ([$class, ...$constructed[1]] as $holding) {
				[$detaches, $read] = $this->detaching($holding);
				$files = [...$files, ...$read];
				if ($detaches) {
					$this->depend($files, $scope);

					return null;
				}
			}

			$forms = [...$forms, ...$constructed[0]];
			$between = [...$between, ...$constructed[1]];
		}

		$this->depend($files, $scope);

		return [array_values(array_unique($forms)), array_values(array_unique($between))];
	}

	// The closed project's assumptions the construction of the classes rests on (AttachmentTracer::constructionTip()).

	/**
	 * @param non-empty-list<string> $classes known to reflection
	 * @return list<string>
	 */
	public function constructionTips(array $classes, Scope $scope): array
	{
		$tips = [];
		foreach ($classes as $class) {
			$tip = $this->tracer->constructionTip($this->reflectionProvider->getClass($class), $scope);
			if ($tip !== null) {
				$tips[$tip] = $tip;
			}
		}

		return array_values($tips);
	}

	// Whether code of the class's hierarchy (its methods, inherited or from traits, and property hooks) detaches a child
	// or may detach one, with the files declaring the hierarchy.

	/**
	 * @return array{bool, list<string>}
	 */
	private function detaching(string $class): array
	{
		if (isset($this->detaching[$class])) {
			return $this->detaching[$class];
		}

		if (!$this->reflectionProvider->hasClass($class)) {
			return $this->detaching[$class] = [true, []];
		}

		$reflection = $this->reflectionProvider->getClass($class);
		$files = [];
		foreach ([$reflection, ...$reflection->getParents()] as $level) {
			foreach ([$level, ...self::traitsOf($level)] as $declaring) {
				$file = $declaring->getFileName();
				if ($file !== null) {
					$files[] = $file;
				}
			}
		}

		$native = $reflection->getNativeReflection();
		foreach ($native->getProperties() as $property) {
			if ($property->hasHooks()) {
				return $this->detaching[$class] = [true, $files];
			}
		}

		foreach ($native->getMethods() as $method) {
			if (self::isNotDetaching($method->getDeclaringClass()->getName())) {
				continue;
			}

			$node = $this->tracer->methodNode($method);
			if ($node === null || self::detaches($node)) {
				return $this->detaching[$class] = [true, $files];
			}
		}

		return $this->detaching[$class] = [false, $files];
	}

	/**
	 * @return list<ClassReflection>
	 */
	private static function traitsOf(ClassReflection $class): array
	{
		$traits = [];
		foreach ($class->getTraits() as $trait) {
			$traits = [...$traits, $trait, ...self::traitsOf($trait)];
		}

		return $traits;
	}

	private static function isNotDetaching(string $class): bool
	{
		foreach (self::NOT_DETACHING as $namespace) {
			if (strncmp($class, $namespace, strlen($namespace)) === 0) {
				return true;
			}
		}

		return false;
	}

	// A call detaching a child, a call by a dynamic name, a function called by a value or through call_user_func(), a
	// detaching method named in a string, or an unset() of an element (offsetUnset() of a container among them).
	private static function detaches(Node $body): bool
	{
		return (new NodeFinder())->findFirst([$body], static function (Node $node): bool {
			if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) {
				return !$node->name instanceof Identifier
					|| in_array($node->name->toLowerString(), ComponentRemovals::DETACHING, true);
			}

			if ($node instanceof FuncCall) {
				return !$node->name instanceof Name
					|| in_array($node->name->toLowerString(), ['call_user_func', 'call_user_func_array'], true);
			}

			if ($node instanceof String_) {
				return in_array(strtolower($node->value), ComponentRemovals::DETACHING, true);
			}

			if ($node instanceof Unset_) {
				foreach ($node->vars as $var) {
					if ($var instanceof ArrayDimFetch) {
						return true;
					}
				}
			}

			return false;
		}) !== null;
	}

	/**
	 * @param list<string> $classes known to reflection
	 * @return list<Described>
	 */
	public function described(array $classes): array
	{
		$described = [];
		foreach ($classes as $class) {
			$described[] = ComponentRemovals::describeClass($this->reflectionProvider->getClass($class));
		}

		return $described;
	}

	// The removals of every analysed file, by the file holding the code (a trait's own) and the line, each untyped
	// parameter waiting for a component given one by the calls that do (ComponentRemovals::fed()), with the site naming
	// both.

	/**
	 * @return list<RemovalSite>
	 */
	public static function removals(CollectedDataNode $node): array
	{
		$arguments = [];
		foreach ($node->get(ComponentArgumentCollector::class) as $file => $entries) {
			foreach ($entries as $entry) {
				foreach ($entry as $argument) {
					$arguments[ComponentRemovals::argumentKey($argument[1], $argument[2])][] = [$argument, $file];
				}
			}
		}

		$sited = [];
		foreach ($arguments as $key => $list) {
			usort(
				$list,
				static fn (array $a, array $b): int => [$a[1], $a[0][4]] <=> [$b[1], $b[0][4]],
			);
			foreach ($list as [$argument, $file]) {
				$sited[$key][] = [
					$argument,
					($argument[5] ?? false ? 'a collection of components at ' : 'a component at ') . $file . ':' . $argument[4],
				];
			}
		}

		$removals = [];
		foreach ($node->get(ComponentRemovalCollector::class) as $file => $entries) {
			foreach ($entries as $entry) {
				foreach ($entry as $removal) {
					$at = $removal[4] ?? $file;
					foreach (ComponentRemovals::fed($removal, $sited) as [$variant, $given]) {
						$site = $at . ':' . $variant[1];
						$removals[] = [
							$at,
							$variant[1],
							$given === null ? $site : sprintf(
								'%s (an untyped parameter given %s)',
								$site,
								$given,
							),
							$variant,
						];
					}
				}
			}
		}

		usort(
			$removals,
			static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]],
		);

		$sites = [];
		foreach ($removals as [, , $site, $removal]) {
			$sites[] = [$site, $removal];
		}

		return $sites;
	}

	// The sites of the removals that may detach a form from an object of the cloned classes or a child between
	// (ComponentRemovals::concerns()).

	/**
	 * @param list<RemovalSite> $removals
	 * @param list<Described> $holders the cloned classes and the children between
	 * @param list<Described> $held the forms and the children between
	 * @return list<string>
	 */
	public static function removedAt(array $removals, array $holders, array $held): array
	{
		$sites = [];
		foreach ($removals as [$site, $removal]) {
			if (ComponentRemovals::concerns($removal, $holders, $held)) {
				$sites[] = $site;
			}
		}

		return array_values(array_unique($sites));
	}

	/**
	 * @param list<string> $files
	 */
	private function depend(array $files, Scope $scope): void
	{
		if (!$scope instanceof DependencyTracker) {
			return;
		}

		foreach (array_unique($files) as $file) {
			if ($file !== $scope->getFile() && $this->tracer->isFirstParty($file)) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}
	}

}
