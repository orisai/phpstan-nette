<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;

/**
 * The conditions around the reads of a template, compared with the conditions around the adds of a form.
 */
interface ReadConditions
{

	/**
	 * Why a condition around the read proves nothing though it reads the same as the one the child is added under, with
	 * the check that does.
	 *
	 * @param ShapeOrigin $origin of the form or container the read is on
	 * @return string|null null where no such condition is around the read
	 */
	public function lookAlike(Expr $read, Scope $scope, ShapeOrigin $origin, string $name): ?string;

}
