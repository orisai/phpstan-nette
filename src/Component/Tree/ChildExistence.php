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

// Whether a read of a child path finds it on an object of a class after its constructor, as the component tree and the
// adds of first-party code answer it, the files and values the answer depends on declared to the scope. Shared by the
// existence rule and every area judging a read of a known class (a template's read of its renderer).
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

	// The presence of the path and the reasons the object may hold children the tree does not name; null where the tree
	// has no answer.

	/**
	 * @return array{Certainty::*, list<string>}|null
	 */
	public function onClass(string $className, string $path, bool $open, Scope $scope): ?array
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
		$reasons = $answer->getOpenReasons();
		$closed = $answer->getPresenceIfClosed();
		if ($closed !== null && $answered !== Certainty::HAPPENS && !$this->isAnonymous($className)) {
			if ($scope instanceof DependencyTracker) {
				$scope->trackValueDependency(ComponentAddValues::class, ComponentAdds::key($className, $path));
			}

			$reasons = $this->adds->reasons($className, $path);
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

	// An anonymous class is known only where its declaration is analysed, not where the result cache asks the value.
	private function isAnonymous(string $className): bool
	{
		return !$this->reflectionProvider->hasClass($className)
			|| $this->reflectionProvider->getClass($className)->isAnonymous();
	}

}
