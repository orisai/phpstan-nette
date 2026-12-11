<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\PendingClassCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function sprintf;
use function strtolower;

/**
 * @phpstan-type Partial array{0: Certainty::*, 1: list<string>, 2: Certainty::*|null, 3: list<string>, 4: string, 5: string, 6?: list<string>, 7?: true, 8?: string}
 * @phpstan-import-type PendingProfile from ComponentAdds
 * @phpstan-import-type Subclass from HierarchyAnswer
 */
// Whether a read of a child path finds it on an object of a class after its constructor, as the component tree and the
// adds of first-party code answer it. The tree answers in the analysis, the files it read declared to the scope; where
// the answer depends on the adds (the class's own map open only for what may be added after the constructor), it is
// pending (ChildExistence::isPending()) until the end of the run judges the adds of every file
// (ComponentAddsJudgementRule). Shared by the existence rule and every area judging a read of a known class.
final class ChildExistence
{

	public const SUBCLASS = 'a subclass may declare its factory';

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private ComponentAdds $adds;

	private TypedAddSites $sites;

	private ?Finality $finality;

	/** @var array<string, array{PendingProfile|null}> */
	private array $profiles = [];

	public function __construct(
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		ComponentAdds $adds,
		TypedAddSites $sites,
		?Finality $finality = null
	)
	{
		$this->finality = $finality;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->adds = $adds;
		$this->sites = $sites;
	}

	// What the end of the run needs of a class a read pending on it asks about (ComponentAdds::pendingProfile()), sent
	// once per analysis of a file.
	public function profile(string $className, Scope $scope): void
	{
		if (!$scope instanceof CollectedDataEmitter || !$this->sites->firstPending($scope->getFile(), $className)) {
			return;
		}

		$this->canonical($className, $scope);
		$profile = ($this->profiles[$className] ??= [$this->adds->pendingProfile($className)])[0];
		if ($profile !== null) {
			$scope->emitCollectedData(PendingClassCollector::class, [$className, $profile]);
		}
	}

	// The reasons a subclass may hold the path's first name, which its class does not hold (design-rulings.md,
	// 2026-12-08), with the tip of the closed project's answer where it rules a subclass declaring the factory out. In a
	// closed project, the counted scanned subclasses declaring its factory, overriding createComponent() or using a trait
	// the index does not read (which may declare either), each named; in an open project a parent reads only what it or
	// its parents define, so a concrete class has none, and an abstract class or an interface the generic one (a subclass
	// elsewhere may declare the factory). Where the index does not answer (a class not scanned), the class is read as
	// written.

	/**
	 * @return array{list<string>, string|null}
	 */
	public function openness(string $className, string $path, Scope $scope): array
	{
		$className = $this->canonical($className, $scope);
		if (!$this->reflectionProvider->hasClass($className)) {
			return [[self::SUBCLASS], null];
		}

		$class = $this->reflectionProvider->getClass($className);
		if ($class->isFinalByKeyword() || $this->finality === null) {
			return [[], null];
		}

		if (!$this->finality->isClosedProject()) {
			return [$class->isAbstract() || $class->isInterface() ? [self::SUBCLASS] : [], null];
		}

		$hierarchy = $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
		if ($hierarchy === null) {
			return [[], null];
		}

		$factory = ContainerLazyRead::factoryMethodFor(ComponentPath::split($path)[0]);
		$reasons = self::declaring($hierarchy->getSubclasses(), $factory);
		if ($reasons !== []) {
			return [$reasons, null];
		}

		$answer = $this->finality->ofClass($class, $scope->getFile());
		if ($answer->isFinal()) {
			return [[], $answer->getTip()];
		}

		$tip = $factory === null
			? sprintf('Closed project: no subclass of %s overrides createComponent().', $className)
			: sprintf('Closed project: no subclass of %s declares %s().', $className, $factory);
		$uncounted = !$hierarchy->countsTests() && self::declaring($hierarchy->getTestSubclasses(), $factory) !== [];

		return [[], $uncounted ? $tip . ' Its test doubles are not counted.' : $tip];
	}

	/**
	 * @param list<Subclass> $subclasses
	 * @return list<string>
	 */
	private static function declaring(array $subclasses, ?string $factory): array
	{
		$reasons = [];
		foreach ($subclasses as $subclass) {
			if ($factory !== null && isset($subclass['methods'][strtolower($factory)])) {
				$reasons[] = sprintf('the subclass %s declares %s()', $subclass['name'], $factory);
			}

			if (isset($subclass['methods']['createcomponent'])) {
				$reasons[] = sprintf('the subclass %s overrides createComponent()', $subclass['name']);
			}

			foreach ($subclass['foreignTraits'] as $trait) {
				$reasons[] = sprintf(
					'the subclass %s uses %s, which the analysis does not read',
					$subclass['name'],
					$trait,
				);
			}
		}

		return $reasons;
	}

	// The tree's answer of the path: its presence, the reasons the object may hold children the tree does not name, the
	// presence were the map closed after the constructor where the adds decide (null otherwise), the reasons a subclass
	// may hold it (openness()), and the class and path asked; null where the tree has no answer.

	/**
	 * @param list<string> $subclassReasons
	 * @return Partial|null
	 */
	public function partial(
		string $className,
		string $path,
		array $subclassReasons,
		Scope $scope,
		?string $closedTip = null
	): ?array
	{
		$className = $this->canonical($className, $scope);
		$answer = $this->children->childOf($className, $path);
		if ($answer === null) {
			return null;
		}

		$answer->track($scope);

		$answered = $answer->getPresence();
		$closed = $answer->getPresenceIfClosed();
		$instance = $answer->getInstanceClasses();
		$pending = $closed !== null && $answered !== Certainty::HAPPENS && !$this->isAnonymous($className);
		foreach ($pending ? $instance : [] as $instanceClass) {
			$pending = $pending && !$this->isAnonymous($instanceClass);
		}

		if ($pending) {
			$this->profile($className, $scope);
			foreach ($instance as $instanceClass) {
				$this->profile($instanceClass, $scope);
			}
		}

		$partial = [$answered, $answer->getOpenReasons(), $pending ? $closed : null, $subclassReasons, $className, $path];
		if ($pending && $instance !== []) {
			$partial[6] = $instance;
		}

		$tips = $closedTip === null ? $answer->getClosedTips() : [$closedTip, ...$answer->getClosedTips()];
		if ($tips !== []) {
			$partial[8] = implode(' ', array_values(array_unique($tips)));
		}

		return $partial;
	}

	// The classes of the child at the path where the tree holds it on every path as objects the trace created, null
	// otherwise; the files the answer was read from declared to the scope.

	/**
	 * @return non-empty-list<string>|null
	 */
	public function createdClasses(string $className, string $path, Scope $scope): ?array
	{
		$answer = $this->children->childOf($className, $path);
		if ($answer === null || $answer->getPresence() !== Certainty::HAPPENS || !$answer->isCreated()) {
			return null;
		}

		$answer->track($scope);

		$classes = $answer->getClasses();

		return $classes === [] ? null : $classes;
	}

	/**
	 * @param Partial $partial
	 */
	public static function isPending(array $partial): bool
	{
		return $partial[2] !== null;
	}

	// The answer of a partial one, given what may add the child where it is pending.

	/**
	 * @param Partial $partial
	 * @return array{Certainty::*, list<string>}
	 */
	public function resolved(array $partial, ?ChildAdds $adds): array
	{
		[$answered, $reasons, $closed, $subclassReasons, $className, $path] = $partial;
		if ($closed !== null && $adds !== null) {
			$reasons = $adds->reasons($className, $path, $partial[6] ?? [], isset($partial[7]));
			if ($reasons === []) {
				$answered = $closed;
			}
		}

		foreach ($answered === Certainty::HAPPENS ? [] : $subclassReasons as $reason) {
			if (!in_array($reason, $reasons, true)) {
				$reasons[] = $reason;
			}
		}

		return [$answered, $reasons];
	}

	// The tips of the closed project's answers that ruled a subclass declaring the factory out.

	/**
	 * @param list<Partial> $partials
	 * @return list<string>
	 */
	public static function closedTips(array $partials): array
	{
		$tips = [];
		foreach ($partials as $partial) {
			if (isset($partial[8]) && !in_array($partial[8], $tips, true)) {
				$tips[] = $partial[8];
			}
		}

		return $tips;
	}

	// The answers of several classes the object may be of: one presence where they agree, maybe where they do not, and
	// the reasons of the classes that may lack the child.

	/**
	 * @param non-empty-list<array{Certainty::*, list<string>}> $answers
	 * @return array{Certainty::*, list<string>}
	 */
	public static function joined(array $answers): array
	{
		$presence = null;
		$reasons = [];
		foreach ($answers as [$answered, $answeredReasons]) {
			$presence = $presence === null || $presence === $answered ? $answered : Certainty::MAYBE;
			foreach ($answered === Certainty::HAPPENS ? [] : $answeredReasons as $reason) {
				if (!in_array($reason, $reasons, true)) {
					$reasons[] = $reason;
				}
			}
		}

		return [$presence === Certainty::UNKNOWN ? Certainty::MAYBE : $presence, $reasons];
	}

	// The class a name stands for (an alias of the scanned code is its original), so both names answer alike.
	private function canonical(string $className, Scope $scope): string
	{
		return $this->finality === null ? $className : $this->finality->canonicalName($className, $scope);
	}

	// An anonymous class is known only where its declaration is analysed, not at the end of the run.
	private function isAnonymous(string $className): bool
	{
		return !$this->reflectionProvider->hasClass($className)
			|| $this->reflectionProvider->getClass($className)->isAnonymous();
	}

}
