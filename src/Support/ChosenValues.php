<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PHPStan\Analyser\Scope;

/**
 * The expressions one of which is the value of an expression choosing among them: a ternary, `??` or a match.
 */
final class ChosenValues
{

	/**
	 * @param Scope|null $scope where given, a value its types prove never chosen is left out
	 * @return non-empty-list<Expr>
	 */
	public static function of(Expr $value, ?Scope $scope = null): array
	{
		while ($value instanceof Assign) {
			$value = $value->expr;
		}

		if ($value instanceof Ternary) {
			$chosen = $scope === null ? null : $scope->getType($value->cond)->toBoolean();
			$first = $value->if ?? $value->cond;
			if ($chosen !== null && $chosen->isTrue()->yes()) {
				return self::of($first, $scope);
			}

			return $chosen !== null && $chosen->isFalse()->yes()
				? self::of($value->else, $scope)
				: [...self::of($first, $scope), ...self::of($value->else, $scope)];
		}

		if ($value instanceof Coalesce) {
			$null = $scope === null ? null : $scope->getType($value->left)->isNull();
			if ($null !== null && $null->no()) {
				return self::of($value->left, $scope);
			}

			return $null !== null && $null->yes()
				? self::of($value->right, $scope)
				: [...self::of($value->left, $scope), ...self::of($value->right, $scope)];
		}

		if (!$value instanceof Match_) {
			return [$value];
		}

		$values = [];
		foreach ($value->arms as $arm) {
			$values = [...$values, ...self::of($arm->body, $scope)];
		}

		return $values === [] ? [$value] : $values;
	}

}
