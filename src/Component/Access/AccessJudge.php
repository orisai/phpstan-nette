<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;

/**
 * Whether the scopes a component is in allow what is done with it, the outermost asked first.
 */
final class AccessJudge
{

	private ComponentScopes $scopes;

	private ScopeUses $uses;

	public function __construct(ComponentScopes $scopes, ScopeUses $uses)
	{
		$this->uses = $uses;
		$this->scopes = $scopes;
	}

	/**
	 * @param Action::*|null $action null for a use of the component itself, which its own class offers
	 */
	public function violation(Position $position, ?string $action, ?ClassReflection $added = null): ?Violation
	{
		$first = null;
		foreach ($position->getCrossed() as $crossed) {
			$first ??= $this->at($crossed, Action::READ, null, true);
		}

		// Judged behind a violation too: the line allowing it is used.
		$violation = $action === null ? null : $this->at($position, $action, $added, false);

		return $first ?? $violation;
	}

	/**
	 * Notes that code the analysis does not read may do anything with the component.
	 */
	public function unseen(Position $position): void
	{
		$scope = $position->getScope();
		$actor = $position->getActor();
		if ($scope !== null && $actor !== Position::INSIDE) {
			$this->uses->note($scope, $actor, null, $position->getPath());
		}
	}

	/**
	 * @param Action::* $action
	 */
	private function at(Position $position, string $action, ?ClassReflection $added, bool $crossing): ?Violation
	{
		$scope = $position->getScope();
		$actor = $position->getActor();

		if ($scope === null || $actor === Position::INSIDE || !$this->scopes->isScope($scope)) {
			return null;
		}

		$this->uses->note($scope, $actor, $action, $position->getPath());

		return $this->scopes->allows($scope, $actor, $action, $position->getPath(), $added)
			? null
			: new Violation($scope, $actor, $action, $position->getPath(), $crossing);
	}

}
