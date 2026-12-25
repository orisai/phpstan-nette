<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;

/**
 * Types a value handed to a template as it is once the template renders, where the scope at the expression knows less.
 */
interface HandedValues
{

	public const TAG = 'orisai.nette.handedValues';

	/**
	 * @param Expr $value an assigned value, an argument or an array item
	 * @param Scope&DependencyTracker $scope
	 * @return Type|null null where the scope's own type holds
	 */
	public function typeOf(Expr $value, Scope $scope): ?Type;

}
