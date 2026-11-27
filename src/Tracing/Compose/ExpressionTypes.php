<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr;
use PHPStan\Type\Type;

// PHPStan's type of an expression of a body the trace reads, at its place in the body, with the files the type depends
// on added to the read set.
interface ExpressionTypes
{

	/**
	 * @param list<string> $readSet
	 */
	public function typeOf(Expr $expr, Frame $frame, array &$readSet): Type;

}
