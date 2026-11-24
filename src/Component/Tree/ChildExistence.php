<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\ComponentAddValues;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Support\PackageType;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function in_array;

/**
 * @phpstan-type Partial array{Certainty::*, list<string>, Certainty::*|null, bool, string, string}
 */
// Whether a read of a child path finds it on an object of a class after its constructor, as the component tree and the
// adds of first-party code answer it, the files and values the answer depends on declared to the scope. The tree's
// answer is partial where the adds decide (the class's own map open only for what may be added after the
// constructor). Shared by the existence rule and every area judging a read of a known class.
final class ChildExistence
{

	public const SUBCLASS = 'a subclass may declare its factory';

	private ComponentChildren $children;

	private ComponentAdds $adds;

	private ReflectionProvider $reflectionProvider;

	private bool $project;

	public function __construct(
		ComponentChildren $children,
		ComponentAdds $adds,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType
	)
	{
		$this->children = $children;
		$this->adds = $adds;
		$this->reflectionProvider = $reflectionProvider;
		$this->project = $packageType->get() === PackageType::PROJECT;
	}

	// A subclass of a class not final may declare the factory.
	public function isOpen(string $className): bool
	{
		return !$this->reflectionProvider->hasClass($className)
			|| !$this->reflectionProvider->getClass($className)->isFinalByKeyword();
	}

	/**
	 * @return array{Certainty::*, list<string>}|null
	 */
	public function onClass(string $className, string $path, bool $open, Scope $scope): ?array
	{
		$partial = $this->partial($className, $path, $open, $scope);
		if ($partial === null) {
			return null;
		}

		if (self::isPending($partial) && $scope instanceof DependencyTracker) {
			$scope->trackValueDependency(ComponentAddValues::class, ComponentAdds::key($className, $path));
		}

		return $this->resolved($partial, $this->adds);
	}

	// The tree's answer of the path: its presence, the reasons the object may hold children the tree does not name, the
	// presence were the map closed after the constructor where the adds decide (null otherwise), whether a subclass may
	// declare the factory, and the class and path asked; null where the tree has no answer.

	/**
	 * @return Partial|null
	 */
	public function partial(string $className, string $path, bool $open, Scope $scope): ?array
	{
		$answer = $this->children->childOf($className, $path);
		if ($answer === null) {
			return null;
		}

		foreach ($answer->getReadFiles() as $file) {
			if ($file !== $scope->getFile() && $scope instanceof DependencyTracker) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		$answered = $answer->getPresence();
		$closed = $answer->getPresenceIfClosed();
		$pending = $closed !== null && $answered !== Certainty::HAPPENS && !$this->isAnonymous($className);

		return [$answered, $answer->getOpenReasons(), $pending ? $closed : null, $open, $className, $path];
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
	public function resolved(array $partial, ?ComponentAdds $adds): array
	{
		[$answered, $reasons, $closed, $open, $className, $path] = $partial;
		if ($closed !== null && $adds !== null) {
			$reasons = $adds->reasons($className, $path);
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
