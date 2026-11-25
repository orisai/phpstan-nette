<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Analyser\Scope;

// isset() of a child read, or a non-throwing read compared with null or checked by instanceof, around the read or
// before it with an early return: PHPStan's own narrowing of the scope.
final class ExistenceGuard
{

	public static function guarded(Expr $receiver, Expr $nameExpr, Scope $scope): bool
	{
		if ($scope->hasExpressionType(new ArrayDimFetch($receiver, $nameExpr))->yes()) {
			return true;
		}

		// The scope keys an expression by its spelling: `false` resolved in a file without a namespace (a compiled
		// template) is `\false`.
		foreach ([new Name('false'), new FullyQualified('false')] as $false) {
			$check = new MethodCall(
				$receiver,
				new Identifier('getComponent'),
				[new Arg($nameExpr), new Arg(new ConstFetch($false))],
			);
			if ($scope->hasExpressionType($check)->yes() && $scope->getType($check)->isNull()->no()) {
				return true;
			}
		}

		return false;
	}

}
