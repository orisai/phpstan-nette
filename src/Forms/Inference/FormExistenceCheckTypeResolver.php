<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Isset_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;

/**
 * PHPStan 2.3.6 reads the receiver of a nested isset()/?? link from the scope state
 * (MutatingScope::getStateType()), which skips the expression type resolvers that give a form
 * variable its shape, so `$form['a']['b'] ?? null` lost a definite path. The links are asked
 * here through Scope::getType(), as 2.3.5 asked them.
 */
final class FormExistenceCheckTypeResolver implements ExpressionTypeResolverExtension
{

	private bool $enabled;

	public function __construct(bool $enabled)
	{
		$this->enabled = $enabled;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		if ($expr instanceof Coalesce) {
			return $this->isDefinitelySet($expr->left, $scope) ? $scope->getType($expr->left) : null;
		}

		if (!$expr instanceof Isset_ || $expr->vars === []) {
			return null;
		}

		foreach ($expr->vars as $var) {
			if (!$this->isDefinitelySet($var, $scope)) {
				return null;
			}
		}

		return new ConstantBooleanType(true);
	}

	private function isDefinitelySet(Expr $expr, Scope $scope): bool
	{
		if (!$expr instanceof ArrayDimFetch) {
			return false;
		}

		$throughForm = false;
		while ($expr instanceof ArrayDimFetch) {
			if ($expr->dim === null) {
				return false;
			}

			$varType = $scope->getType($expr->var);
			if (
				!$varType->hasOffsetValueType($scope->getType($expr->dim))->yes()
				|| !$scope->getType($expr)->isNull()->no()
			) {
				return false;
			}

			$throughForm = $throughForm || $varType instanceof FormShapeType || $varType instanceof FormReplicatorType;
			$expr = $expr->var;
		}

		return $throughForm && $scope->getType($expr)->isNull()->no();
	}

}
