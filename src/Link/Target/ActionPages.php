<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

/**
 * Whether a presenter renders a page for an action that has neither its action nor its render method.
 */
interface ActionPages
{

	/**
	 * @param string $name the presenter name the presenter runs under
	 * @param Scope&DependencyTracker $scope
	 * @return bool|null null where it cannot be told
	 */
	public function hasPage(ClassReflection $presenter, string $name, string $action, Scope $scope): ?bool;

}
