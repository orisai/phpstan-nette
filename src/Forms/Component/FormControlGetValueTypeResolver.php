<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\NativeRead;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;
use function spl_object_id;

/**
 * `$form['field']->getValue()`, typed as the matching member of `$form->getValues()`.
 * runs first and short-circuits, so the precise type wins for every control.
 */
final class FormControlGetValueTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	/** @var array<string, true> */
	private array $resolving = [];

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// Validated on first use: PHPStan builds extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || !$expr instanceof MethodCall || NativeRead::isAsked($scope)) {
			return null;
		}

		return $this->model->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toString() !== 'getValue'
			|| $expr->isPartialFunctionApplication()
			|| $expr->getArgs() !== []
			|| $scope->hasExpressionType($expr)->yes()
		) {
			return null;
		}

		$this->guard->validate();

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			return $this->model->resolveControlValueType($expr->var, $scope);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

}
