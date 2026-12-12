<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\Forms\Container as FormsContainer;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tracing\AttachmentTrace;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Trace\Hierarchy\Finality;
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

	private ComponentChildren $children;

	private ChildExistence $existence;

	private ?Finality $finality;

	/** @var array<string, array{bool, list<string>}> */
	private array $detaching = [];

	public function __construct(
		AttachmentTracer $tracer,
		ReflectionProvider $reflectionProvider,
		ComponentChildren $children,
		ChildExistence $existence,
		?Finality $finality = null
	)
	{
		$this->tracer = $tracer;
		$this->reflectionProvider = $reflectionProvider;
		$this->children = $children;
		$this->existence = $existence;
		$this->finality = $finality;
	}

	// A clone of `$this` the trace proves on some paths only once the class's children of a name are known
	// (AttachmentTrace::deferredAt()), with what the analysis decides of each name: the class asked and the forms its
	// factory or constructor gives it, kept only where every object they give is a form the trace created keeping
	// nette/forms' __clone(), the class's tree is open for nothing but what a method running after the constructor may
	// add, and every object of the class runs the class's own factory (a final class, or a closed project in which no
	// scanned subclass declares the factory); the adds of every file decide the rest at the end of the run
	// (GuardedClonePendingJudgement). Null where a path keeps no alternative.

	/**
	 * @return array{non-empty-list<non-empty-list<array{string|null, list<string>}>>, array<string, array{string, list<string>}>, list<string>}|null
	 */
	public function deferredAt(Expr $clone, Scope $scope): ?array
	{
		$class = $scope->getClassReflection();
		$trace = $class === null ? null : $this->tracer->traceAt($scope);
		$paths = $trace === null ? null : $trace->deferredAt($clone);
		if ($class === null || $trace === null || $paths === null) {
			return null;
		}

		$this->depend($trace->getReadFiles(), $scope);
		$names = [];
		$refused = [];
		$tips = [];
		$kept = [];
		foreach ($paths as $alternatives) {
			$left = [];
			foreach ($alternatives as $alternative) {
				$name = $alternative[0];
				if ($name !== null && !isset($names[$name]) && !isset($refused[$name])) {
					$decided = $this->decided($class, $name, $scope);
					if ($decided === null) {
						$refused[$name] = true;
					} else {
						$names[$name] = [$decided[0], $decided[1]];
						$tips = [...$tips, ...$decided[2]];
					}
				}

				if ($name === null || isset($names[$name])) {
					$left[] = $alternative;
				}
			}

			if ($left === []) {
				return null;
			}

			$kept[] = $left;
		}

		return [$kept, $names, array_values(array_unique($tips))];
	}

	/**
	 * @return array{string, list<string>, list<string>}|null
	 */
	private function decided(ClassReflection $class, string $name, Scope $scope): ?array
	{
		if ($class->isAnonymous()) {
			return null;
		}

		$tips = [];
		if (!$class->isFinalByKeyword()) {
			if ($this->finality === null || !$this->finality->isClosedProject()) {
				return null;
			}

			[$reasons, $tip] = $this->existence->openness($class->getName(), $name, $scope);
			if ($reasons !== []) {
				return null;
			}

			if ($tip !== null) {
				$tips[] = $tip;
			}
		}

		$className = $this->finality === null ? $class->getName() : $this->finality->canonicalName(
			$class->getName(),
			$scope,
		);
		$answer = $this->children->childOf($className, $name);
		if ($answer === null) {
			return null;
		}

		$answer->track($scope);
		// Open for nothing but what a method running after the constructor may add (the presence were it closed known).
		$closed = $answer->getPresenceIfClosed();
		if ($answer->getOpenReasons() !== [] && $closed === null) {
			return null;
		}

		$forms = [];
		if (($closed ?? $answer->getPresence()) !== Certainty::NEVER) {
			if (!$answer->isCreated() || $answer->getClasses() === []) {
				return null;
			}

			foreach ($answer->getClasses() as $formClass) {
				if (!$this->keepsFormsClone($formClass)) {
					return null;
				}

				$forms[] = $formClass;
			}
		}

		$this->existence->profile($className, $scope);

		return [$className, $forms, [...$tips, ...$answer->getClosedTips()]];
	}

	private function keepsFormsClone(string $class): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$reflection = $this->reflectionProvider->getClass($class);

		return $reflection->is(FormsContainer::class)
			&& $reflection->hasNativeMethod('__clone')
			&& $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName() === FormsContainer::class;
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
