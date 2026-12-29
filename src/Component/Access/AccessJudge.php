<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;

/**
 * Whether the scopes a component is in allow what is done with it, the outermost asked first.
 */
final class AccessJudge
{

	private ComponentScopes $scopes;

	public function __construct(ComponentScopes $scopes)
	{
		$this->scopes = $scopes;
	}

	/**
	 * @param Action::*|null $action null for a use of the component itself, which its own class offers
	 */
	public function violation(Position $position, ?string $action, ?ClassReflection $added = null): ?Violation
	{
		foreach ($position->getCrossed() as $crossed) {
			$violation = $this->at($crossed, Action::READ, null, true);
			if ($violation !== null) {
				return $violation;
			}
		}

		return $action === null ? null : $this->at($position, $action, $added, false);
	}

	/**
	 * @param Action::* $action
	 */
	private function at(Position $position, string $action, ?ClassReflection $added, bool $crossing): ?Violation
	{
		$scope = $position->getScope();
		$actor = $position->getActor();

		return $scope === null
			|| !$this->scopes->isScope($scope)
			|| $actor === Position::INSIDE
			|| $this->scopes->allows($scope, $actor, $action, $position->getPath(), $added)
			? null
			: new Violation($scope, $actor, $action, $position->getPath(), $crossing);
	}

}
