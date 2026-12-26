<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\NativeRead;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;

/**
 * Types a bare handler-param form variable (`$form` of an onSuccess/onClick handler) as the class the form is
 * registered with, only ever a strict subtype of the declared type, while it holds what the handler was given.
 */
final class HandlerParamFormTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// Validated on first use: PHPStan builds extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || !$expr instanceof Variable || NativeRead::isAsked($scope)) {
			return null;
		}

		$this->guard->validate();

		return $this->model->handlerParamType($expr, $scope);
	}

}
