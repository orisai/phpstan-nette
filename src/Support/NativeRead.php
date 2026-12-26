<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;

/**
 * The native type of a read an expression type resolver traces: PHPStan's own, from the native declarations.
 */
final class NativeRead
{

	private const ATTRIBUTE = 'orisaiNativeRead';

	private function __construct()
	{
	}

	/** Whether the scope is asked for the types PHP itself guarantees. */
	public static function isAsked(Scope $scope): bool
	{
		// @phpstan-ignore phpstanApi.class (PHPStan's own scope)
		return $scope instanceof MutatingScope && $scope->nativeTypesPromoted;
	}

	/**
	 * @param Scope $scope a scope of native types
	 * @return Type|null null where no resolver traces the read or PHPStan's own answer is being asked for
	 */
	public static function type(Expr $expr, Scope $scope): ?Type
	{
		if (
			$expr->getAttribute(self::ATTRIBUTE) === true
			|| ($expr instanceof ArrayDimFetch
				&& ($expr->dim === null || $scope->getType($expr->var)->isArray()->yes()))
		) {
			return null;
		}

		// PHPStan keeps with the expression that every resolver declined it, for its other type too: a copy is asked.
		$copy = clone $expr;
		$copy->setAttribute(self::ATTRIBUTE, true);

		return $scope->getType($copy);
	}

}
