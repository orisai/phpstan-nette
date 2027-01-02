<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * Reads the callable of `Closure::fromCallable()`, which the created closure calls.
 */
final class ClosureFromCallable
{

	/**
	 * @return Expr the callable the closure is created of, the expression itself where it is no such call
	 */
	public static function callable(Expr $expr): Expr
	{
		if (
			!$expr instanceof StaticCall
			|| $expr->isPartialFunctionApplication()
			|| !$expr->class instanceof Name
			|| $expr->class->toLowerString() !== 'closure'
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'fromcallable'
		) {
			return $expr;
		}

		$argument = $expr->getArgs()[0] ?? null;

		return $argument === null || $argument->unpack ? $expr : self::callable($argument->value);
	}

}
