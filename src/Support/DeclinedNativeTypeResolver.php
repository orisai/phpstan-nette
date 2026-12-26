<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;
use function in_array;
use function is_string;

/**
 * Answers the native type the resolvers before it declined for an expression they may trace, as PHPStan would not ask
 * them for its type afterwards.
 */
final class DeclinedNativeTypeResolver implements ExpressionTypeResolverExtension
{

	private const METHODS = ['getvalue', 'getvalues', 'getuntrustedvalues', 'getunsafevalues', 'getform'];

	private const PROPERTIES = ['parameters', 'values'];

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!NativeRead::isAsked($scope)) {
			return null;
		}

		if ($expr instanceof Variable) {
			return is_string($expr->name) && $expr->name !== 'this' && !$scope->hasVariableType($expr->name)->no()
				? $scope->getVariableType($expr->name)
				: null;
		}

		return self::mayBeTraced($expr, $scope) ? NativeRead::own($expr, $scope) : null;
	}

	private static function mayBeTraced(Expr $expr, Scope $scope): bool
	{
		if ($expr instanceof MethodCall) {
			return $expr->name instanceof Identifier
				&& in_array($expr->name->toLowerString(), self::METHODS, true);
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->name instanceof Identifier && in_array($expr->name->toString(), self::PROPERTIES, true);
		}

		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim !== null && $scope->getType($expr->dim)->getConstantScalarValues() === [];
		}

		if ($expr instanceof Coalesce) {
			return $expr->left instanceof ArrayDimFetch;
		}

		if (!$expr instanceof Isset_) {
			return false;
		}

		foreach ($expr->vars as $var) {
			if (!$var instanceof ArrayDimFetch) {
				return false;
			}
		}

		return true;
	}

}
