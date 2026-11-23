<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;

/**
 * A field of the values array read by a name that is not a constant is mixed, not the union of the fields the shape
 * knows: another package may have added the field read (design ruling of 2026-11-23). An ArrayHash and a mapped object
 * already read such a name as mixed.
 */
final class DynamicValueReadTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ValuesOrigin $origin;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->origin = new ValuesOrigin($model);
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$this->enabled
			|| !$expr instanceof ArrayDimFetch
			|| $expr->dim === null
			|| $scope->getType($expr->dim)->getConstantScalarValues() !== []
			|| !$scope->getType($expr->var)->isConstantArray()->yes()
			|| $scope->hasExpressionType($expr)->yes()
		) {
			return null;
		}

		$this->guard->validate();

		return $this->origin->shape($expr->var, $expr, $scope, true) === null ? null : new MixedType();
	}

}
