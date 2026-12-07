<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\PendingClassCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\FinalityAnswer;
use OriPhpstan\Trace\Support\PackageType;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function in_array;

/**
 * @phpstan-type Partial array{0: Certainty::*, 1: list<string>, 2: Certainty::*|null, 3: bool, 4: string, 5: string, 6?: list<string>, 7?: true, 8?: string}
 * @phpstan-import-type PendingProfile from ComponentAdds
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

	private bool $project;

	private ComponentAdds $adds;

	private TypedAddSites $sites;

	private ?Finality $finality;

	/** @var array<string, array{PendingProfile|null}> */
	private array $profiles = [];

	public function __construct(
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType,
		ComponentAdds $adds,
		TypedAddSites $sites,
		?Finality $finality = null
	)
	{
		$this->finality = $finality;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->project = $packageType->get() === PackageType::PROJECT;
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

		$profile = ($this->profiles[$className] ??= [$this->adds->pendingProfile($className)])[0];
		if ($profile !== null) {
			$scope->emitCollectedData(PendingClassCollector::class, [$className, $profile]);
		}
	}

	// Whether a subclass may declare the factory: of a class a scanned subclass of the closed project extends (an
	// abstract one too) or a counted test double replaces (Finality, as HierarchyOverrides::subclassed()); where nothing
	// is known of the subclasses (an open project, a class not scanned), the class is read as written. With the tip of
	// the closed project's answer where it rules a subclass out.

	/**
	 * @return array{bool, string|null}
	 */
	public function openness(string $className, Scope $scope): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return [true, null];
		}

		$class = $this->reflectionProvider->getClass($className);
		if ($class->isFinalByKeyword()) {
			return [false, null];
		}

		if ($this->finality === null) {
			return [false, null];
		}

		$answer = $this->finality->ofClass($class, $scope->getFile(), $scope);

		$subclassed = in_array(
			$answer->getReason(),
			[FinalityAnswer::EXTENDED, FinalityAnswer::DOUBLED, FinalityAnswer::UNKNOWN_DOUBLES],
			true,
		);

		return [$subclassed, $answer->isFinal() ? $answer->getTip() : null];
	}

	// The tree's answer of the path: its presence, the reasons the object may hold children the tree does not name, the
	// presence were the map closed after the constructor where the adds decide (null otherwise), whether a subclass may
	// declare the factory, and the class and path asked; null where the tree has no answer.

	/**
	 * @return Partial|null
	 */
	public function partial(
		string $className,
		string $path,
		bool $open,
		Scope $scope,
		?string $closedTip = null
	): ?array
	{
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

		$partial = [$answered, $answer->getOpenReasons(), $pending ? $closed : null, $open, $className, $path];
		if ($pending && $instance !== []) {
			$partial[6] = $instance;
		}

		if ($closedTip !== null) {
			$partial[8] = $closedTip;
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
		[$answered, $reasons, $closed, $open, $className, $path] = $partial;
		if ($closed !== null && $adds !== null) {
			$reasons = $adds->reasons($className, $path, $partial[6] ?? [], isset($partial[7]));
			if ($reasons === []) {
				$answered = $closed;
				$open = $open && !$this->project;
			}
		}

		if ($open && $answered !== Certainty::HAPPENS && !in_array(self::SUBCLASS, $reasons, true)) {
			$reasons[] = self::SUBCLASS;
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

	// An anonymous class is known only where its declaration is analysed, not at the end of the run.
	private function isAnonymous(string $className): bool
	{
		return !$this->reflectionProvider->hasClass($className)
			|| $this->reflectionProvider->getClass($className)->isAnonymous();
	}

}
