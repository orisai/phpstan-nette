<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;

/** An area that knows which object an expression reads a child of where the types of the expression do not say. */
interface OverrideSource
{

	/**
	 * @return array{string|null, bool}|null the override of the component model's offsetGet() (`Class::offsetGet()`) the
	 *   read runs, null in it for none, and whether only objects of a subclass run it; null where the source does not
	 *   know the object
	 */
	public function overrideOf(Expr $read, Scope $scope): ?array;

	/** The method the scope is in where the tracing does not read its file. */
	public function bodyAt(Scope $scope): ?ClassMethod;

}
