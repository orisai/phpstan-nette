<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\Forms\Container as FormsContainer;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tracing\AttachmentTrace;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use OriPhpstan\Trace\Support\SentText;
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
use function implode;
use function in_array;
use function sprintf;
use function strlen;
use function strncmp;
use function strtolower;
use function usort;

/**
 * What a clone copies of the children attached to the object it clones, as the component trace of the body holding it
 * or the construction of the value's final class answers; at the end of the run, which removals may detach them.
 *
 * @phpstan-type RemovalSite array{string, Removal, string}
 * @phpstan-import-type Described from ComponentRemovals
 * @phpstan-import-type Removal from ComponentRemovals
 * @phpstan-import-type Subclass from HierarchyAnswer
 */
final class ClonedChildren
{

	/**
	 * The component model's own API and nette/application's classes, none of which detaches a child unless called to
	 * (nette/component-model 3.0 to 4.0, nette/application 3.1 to 3.3).
	 */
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

	/**
	 * A clone of `$this` the trace proves on some paths only once the class's children of a name are known, with what
	 * the analysis decides of each name; kept only where every object of the class is of a class judged here.
	 *
	 * @return array{non-empty-list<non-empty-list<array{string|null, list<string>}>>|null, array<string, array{list<string>, list<string>, list<string>}>, list<string>, list<string>}|null the
	 *   alternatives of each path (null where a path keeps none), per name the classes whose adds the end of the run
	 *   judges, the forms given and the subclass reasons, and last the reasons naming a subclass that kept a name from
	 *   being proven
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
		$refusals = [];
		$tips = [];
		$kept = [];
		foreach ($paths as $alternatives) {
			$left = [];
			foreach ($alternatives as $alternative) {
				$name = $alternative[0];
				if ($name !== null && !isset($names[$name]) && !isset($refused[$name])) {
					$decided = $this->decided($class, $name, $scope, $refusals);
					if ($decided === null) {
						$refused[$name] = true;
					} else {
						$names[$name] = [$decided[0], $decided[1], $decided[3]];
						$tips = [...$tips, ...$decided[2]];
					}
				}

				if ($name === null || isset($names[$name])) {
					$left[] = $alternative;
				}
			}

			if ($left === []) {
				$kept = null;

				break;
			}

			$kept[] = $left;
		}

		return [$kept, $names, array_values(array_unique($tips)), array_values(array_unique($refusals))];
	}

	/**
	 * @param list<string> $refusals
	 * @return array{list<string>, list<string>, list<string>, list<string>}|null
	 */
	private function decided(ClassReflection $class, string $name, Scope $scope, array &$refusals): ?array
	{
		if ($class->isAnonymous()) {
			return null;
		}

		$className = $this->finality === null ? $class->getName() : $this->finality->canonicalName(
			$class->getName(),
			$scope,
		);
		$judged = $this->judgedClasses($class, $className, $name, $scope, $refusals);
		if ($judged === null) {
			return null;
		}

		[$classes, $tips, $judgedReasons] = $judged;
		$forms = [];
		foreach ($classes as $judgedClass) {
			$decided = $this->decidedFor($judgedClass, $name, $classes !== [$className], $scope);
			if ($decided === null) {
				if ($judgedClass !== $className) {
					$refusals[] = sprintf(
						"the subclass %s may hold a component under '%s' not known to be a form",
						$judgedClass,
						$name,
					);
				}

				return null;
			}

			$forms = [...$forms, ...$decided[0]];
			$tips = [...$tips, ...$decided[1]];
		}

		$added = array_values(array_unique([$className, ...$classes]));
		foreach ($added as $addedClass) {
			$this->existence->profile($addedClass, $scope);
		}

		return [$added, array_values(array_unique($forms)), $tips, $judgedReasons];
	}

	/**
	 * The classes whose factory and constructor give every object of the class its children under the name, with the
	 * closed project's assumptions and the subclass reasons of the adds index they answer.
	 *
	 * @param list<string> $refusals
	 * @return array{non-empty-list<string>, list<string>, list<string>}|null null where the objects of the class may
	 *   run a factory not judged here
	 */
	private function judgedClasses(
		ClassReflection $class,
		string $className,
		string $name,
		Scope $scope,
		array &$refusals
	): ?array
	{
		if ($class->isFinalByKeyword()) {
			return [[$className], [], []];
		}

		if ($this->finality === null || !$this->finality->isClosedProject()) {
			return null;
		}

		$hierarchy = $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
		$factory = ContainerLazyRead::factoryMethodFor($name);
		$described = $factory ?? 'createComponent';
		// A generated double replaces the factory with a stub whose clone does not reach nette/forms' __clone().
		if (
			$hierarchy !== null
			&& $hierarchy->countsTests()
			&& ($hierarchy->getDoubles() !== [] || $hierarchy->getUnknownDoubles() !== [])
		) {
			$refusals[] = sprintf('a test double of it may replace %s()', $described);

			return null;
		}

		$abstract = $class->isAbstract() || $class->isInterface();
		$changing = $factory === null
			? ['createcomponent', '__construct']
			: ['createcomponent', '__construct', strtolower($factory)];
		$selected = $hierarchy === null
			? null
			: $this->tracer->concreteSubclassesOf(
				$class,
				$abstract ? null : $changing,
			);
		if ($hierarchy === null || $selected === null || ($selected[0] === [] && !$selected[1])) {
			[$reasons, $tip] = $this->existence->openness($className, $name, $scope);

			return $reasons === [] ? [[$className], $tip === null ? [] : [$tip], []] : null;
		}

		foreach ($hierarchy->getSubclasses() as $subclass) {
			foreach ($subclass['foreignTraits'] as $trait) {
				$refusals[] = sprintf(
					'the subclass %s uses %s, which the analysis does not read',
					$subclass['name'],
					$trait,
				);

				return null;
			}
		}

		if ($selected[1]) {
			$refusals[] = $abstract
				? 'an anonymous class extends it'
				: sprintf('an anonymous subclass overrides %s()', $described);

			return null;
		}

		$subclasses = [];
		foreach ($selected[0] as $subclass) {
			$subclasses[] = $this->finality->canonicalName($subclass, $scope);
		}

		// Every object of a subclass declaring the factory is of a judged class, an abstract one's of its concrete ones.
		$reasons = [];
		foreach ($hierarchy->getSubclasses() as $subclass) {
			if ($factory !== null) {
				$reasons[] = sprintf('the subclass %s declares %s()', $subclass['name'], $factory);
			}

			$reasons[] = sprintf('the subclass %s overrides createComponent()', $subclass['name']);
		}

		$tip = $abstract
			? sprintf('Closed project: the concrete subclasses of %s are %s.', $className, implode(', ', $subclasses))
			: sprintf(
				'Closed project: the concrete subclasses of %s that may run another %s() or constructor are %s.',
				$className,
				$factory === null ? 'createComponent' : $factory . '(), createComponent',
				implode(', ', $subclasses),
			);
		if (!$hierarchy->countsTests() && self::overriding($hierarchy->getTestSubclasses(), $factory, $abstract)) {
			$tip .= ' Its test doubles are not counted.';
		}

		return [$abstract ? $subclasses : [$className, ...$subclasses], [$tip], $reasons];
	}

	/**
	 * @param list<Subclass> $subclasses
	 */
	private static function overriding(array $subclasses, ?string $factory, bool $abstract): bool
	{
		foreach ($subclasses as $subclass) {
			if (
				$abstract
				|| isset($subclass['methods']['createcomponent'])
				|| ($factory !== null && isset($subclass['methods'][strtolower($factory)]))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The forms the factory or constructor of the class gives its objects under the name, with the closed project's
	 * assumptions of the answer.
	 *
	 * @return array{list<string>, list<string>}|null null where an object they give may be no form the trace created
	 *   keeping nette/forms' __clone(), or the class's tree is open for more than what a method running after the
	 *   constructor may add
	 */
	private function decidedFor(string $className, string $name, bool $exact, Scope $scope): ?array
	{
		$answer = $exact
			? $this->children->exactChildOf($className, $name)
			: $this->children->childOf($className, $name);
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

		return [$forms, $answer->getClosedTips()];
	}

	private function keepsFormsClone(string $class): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false; // @codeCoverageIgnore a created class is one reflection had when the trace allocated it
		}

		$reflection = $this->reflectionProvider->getClass($class);

		return $reflection->is(FormsContainer::class)
			&& $reflection->hasNativeMethod('__clone')
			&& $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName() === FormsContainer::class;
	}

	/**
	 * The concrete scanned subclasses of the class a value of it may be in a closed project, whose factories it may
	 * run; none in an open project, for an anonymous subclass, or where the index does not answer.
	 *
	 * @return list<ClassReflection>
	 */
	public function concreteSubclasses(ClassReflection $class, Scope $scope): array
	{
		if (
			$this->finality === null
			|| !$this->finality->isClosedProject()
			|| $class->isFinalByKeyword()
			|| $class->isAnonymous()
		) {
			return [];
		}

		$hierarchy = $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
		$subclasses = [];
		foreach ($hierarchy === null ? [] : $hierarchy->getConcreteSubclasses() as $subclass) {
			if ($subclass['name'] !== 'class@anonymous' && $this->reflectionProvider->hasClass($subclass['name'])) {
				$subclasses[] = $this->reflectionProvider->getClass($subclass['name']);
			}
		}

		return $subclasses;
	}

	/**
	 * The forms containers attached to every object the clone copies, as children or under children, on every path
	 * reaching it.
	 *
	 * @return array{non-empty-list<string>, list<string>}|null the classes of the forms and of the children between;
	 *   null where a path may copy none, or inside a closure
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

	/**
	 * Whether the trace of the body holding the clone of a value it holds proves no path reaches it: it lies in an arm
	 * every path the trace handed was refused on.
	 */
	public function refusedAt(Expr $clone, Expr $cloned, Scope $scope): bool
	{
		$trace = AttachmentTrace::holdsValueOf($cloned) ? $this->tracer->traceAt($scope) : null;
		if ($trace === null) {
			return false;
		}

		$this->depend($trace->getReadFiles(), $scope);

		return !$trace->reachesClone($clone) && $trace->isRefused($clone);
	}

	/**
	 * The forms containers the construction of each class attaches on every path, as children or under children, where
	 * each class is constructed as written and nothing in its hierarchy or a child's between may detach a child.
	 *
	 * @param non-empty-list<string> $classes
	 * @return array{non-empty-list<string>, list<string>}|null the classes of the forms and of the children between;
	 *   null otherwise
	 */
	public function formsConstructed(array $classes, Expr $clone, Scope $scope): ?array
	{
		$forms = [];
		$between = [];
		$files = [];
		$exact = [];
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return null; // @codeCoverageIgnore reflection knows every class the callers pass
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

	/**
	 * The closed project's assumptions the construction of the classes rests on.
	 *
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

	/**
	 * Whether code of the class's hierarchy (its methods, inherited or from traits, and property hooks) detaches a
	 * child or may detach one.
	 *
	 * @return array{bool, list<string>} the answer and the files declaring the hierarchy
	 */
	private function detaching(string $class): array
	{
		if (isset($this->detaching[$class])) {
			return $this->detaching[$class];
		}

		if (!$this->reflectionProvider->hasClass($class)) {
			return $this->detaching[$class] = [true, []]; // @codeCoverageIgnore reflection knows every class the callers pass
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

	/**
	 * A call detaching a child, a call by a dynamic name, a function called by a value or through call_user_func(), a
	 * detaching method named in a string, or an unset() of an element.
	 */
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

	/**
	 * The removals of every analysed file, by the file holding the code (a trait's own) and the line, each untyped
	 * parameter waiting for a component given one by the calls that do.
	 *
	 * @return list<RemovalSite>
	 */
	public static function removals(CollectedDataNode $node): array
	{
		$arguments = [];
		foreach (SentText::decode($node->get(ComponentArgumentCollector::class)) as $file => $entries) {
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
					($argument[5] ?? false ? 'a collection of components in ' : 'a component in ') . $file,
				];
			}
		}

		$removals = [];
		foreach (SentText::decode($node->get(ComponentRemovalCollector::class)) as $file => $entries) {
			foreach ($entries as $entry) {
				foreach ($entry as $removal) {
					$at = $removal[4] ?? $file;
					foreach (ComponentRemovals::fed($removal, $sited) as [$variant, $given]) {
						$removals[] = [
							$at,
							$variant[1],
							$given === null ? $at : sprintf(
								$variant[0] === ComponentRemovals::PASSED_ON
									? '%s (an untyped parameter given %s, passed on to code the analysis does not follow)'
									: '%s (an untyped parameter given %s)',
								$at,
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
		foreach ($removals as [, $line, $site, $removal]) {
			$sites[] = [$site, $removal, $line . ':' . $site];
		}

		return $sites;
	}

	/**
	 * The file of each removal that may detach a form from an object of the cloned classes or a child between.
	 *
	 * @param list<RemovalSite> $removals
	 * @param list<Described> $holders the cloned classes and the children between
	 * @param list<Described> $held the forms and the children between
	 * @return list<string>
	 */
	public static function removedAt(array $removals, array $holders, array $held): array
	{
		$sites = [];
		foreach ($removals as [$site, $removal, $place]) {
			if (ComponentRemovals::concerns($removal, $holders, $held)) {
				$sites[$place] = $site;
			}
		}

		return array_values($sites);
	}

	/**
	 * @param list<string> $files
	 */
	private function depend(array $files, Scope $scope): void
	{
		if (!$scope instanceof DependencyTracker) {
			return; // @codeCoverageIgnore a Scope implementation other than PHPStan's
		}

		foreach (array_unique($files) as $file) {
			if ($file !== $scope->getFile() && $this->tracer->isFirstParty($file)) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}
	}

}
