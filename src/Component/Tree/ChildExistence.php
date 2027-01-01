<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\DeclaredHierarchy;
use OriPhpstan\Nette\Component\Adds\PendingClassCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node\Expr;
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
 * Whether a read of a child path finds it on an object of a class after its constructor, as the component tree and the
 * adds of first-party code answer it; pending until the end of the run where the answer depends on the adds.
 *
 * @phpstan-type Partial array{0: Certainty::*, 1: list<string>, 2: Certainty::*|null, 3: list<string>, 4: string, 5: string, 6?: list<string>, 7?: true, 8?: string}
 * @phpstan-import-type PendingProfile from ComponentAdds
 * @phpstan-import-type Subclass from HierarchyAnswer
 */
final class ChildExistence
{

	public const SUBCLASS = 'a subclass may declare its factory';

	public const SUBCLASS_OVERRIDES = 'the subclass %s overrides %s()';

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private ComponentAdds $adds;

	private TypedAddSites $sites;

	private MultiplierRows $multipliers;

	private ?Finality $finality;

	/** @var array<string, array{PendingProfile|null}> */
	private array $profiles = [];

	public function __construct(
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		ComponentAdds $adds,
		TypedAddSites $sites,
		MultiplierRows $multipliers,
		?Finality $finality = null
	)
	{
		$this->finality = $finality;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->adds = $adds;
		$this->sites = $sites;
		$this->multipliers = $multipliers;
	}

	/**
	 * Whether a read or a check of the name creates the child, the receiver being a multiplier that gives every one.
	 */
	public function isCreatedByReading(Expr $receiver, string $name, Scope $scope): bool
	{
		return $this->multipliers->creates($receiver, $name, $scope);
	}

	/**
	 * What the end of the run needs of a class a read pending on it asks about (ComponentAdds::pendingProfile()), sent
	 * once per analysis of a file.
	 */
	public function profile(string $className, Scope $scope): void
	{
		$className = $this->canonical($className, $scope);
		if (!$scope instanceof CollectedDataEmitter || !$this->sites->firstPending($scope->getFile(), $className)) {
			return;
		}

		$profile = ($this->profiles[$className] ??= [$this->adds->pendingProfile($className)])[0];
		if ($profile !== null) {
			$scope->emitCollectedData(PendingClassCollector::class, SentText::encode([$className, $profile]));
		}
	}

	/**
	 * The reasons a subclass may hold the path's first name, which its class does not hold, with the tip of the closed
	 * project's answer where it excludes a subclass declaring the factory.
	 *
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

			foreach (DeclaredHierarchy::READING as $method) {
				if (isset($subclass['methods'][strtolower($method)])) {
					$reasons[] = sprintf(self::SUBCLASS_OVERRIDES, $subclass['name'], $method);
				}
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

	/**
	 * The tree's answer of the path.
	 *
	 * @param list<string> $subclassReasons
	 * @return Partial|null its presence, the reasons the object may hold children the tree does not name, the presence
	 *   were the map closed after the constructor where the adds decide (null otherwise), the reasons a subclass may
	 *   hold it, and the class and path asked; null where the tree has no answer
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

	/**
	 * The classes of the child at the path where the tree holds it on every path as objects the trace created, null
	 * otherwise; the files the answer was read from declared to the scope.
	 *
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
	 * @return Partial the same with a reason more that a subclass may hold the child
	 */
	public static function openedBy(array $partial, string $reason): array
	{
		if (!in_array($reason, $partial[3], true)) {
			$partial[3][] = $reason;
		}

		return $partial;
	}

	/**
	 * @param Partial $partial
	 */
	public static function isPending(array $partial): bool
	{
		return $partial[2] !== null;
	}

	/**
	 * The answer of a partial one, given what may add the child where it is pending.
	 *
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

	/**
	 * The answer as a read takes it: a multiplier is trusted to give the child where nothing is known of its factory.
	 *
	 * @param array{Certainty::*, list<string>} $answer
	 * @return array{Certainty::*, list<string>}
	 */
	public static function ofRead(array $answer): array
	{
		return $answer === [Certainty::MAYBE, [ContainerLazyRead::UNREAD_FACTORY]]
			? [Certainty::HAPPENS, []]
			: $answer;
	}

	/**
	 * The tips of the closed project's answers that exclude a subclass declaring the factory.
	 *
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

	/**
	 * The answers of several classes the object may be of: one presence where they agree, maybe where they do not, and
	 * the reasons of the classes that may lack the child.
	 *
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

	/**
	 * The class a name stands for (an alias of the scanned code is its original), so both names answer alike.
	 */
	private function canonical(string $className, Scope $scope): string
	{
		return $this->finality === null ? $className : $this->finality->canonicalName($className, $scope);
	}

	/**
	 * An anonymous class is known only where its declaration is analysed, not at the end of the run.
	 */
	private function isAnonymous(string $className): bool
	{
		return !$this->reflectionProvider->hasClass($className)
			|| $this->reflectionProvider->getClass($className)->isAnonymous();
	}

}
