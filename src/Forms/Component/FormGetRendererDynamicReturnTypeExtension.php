<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Form;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/**
 * Form::getRenderer() of a form whose shape knows its renderer: the renderer setRenderer() set, the default one where
 * none was set.
 */
final class FormGetRendererDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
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

	public function getClass(): string
	{
		return Form::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		return $this->enabled && $methodReflection->getName() === 'getRenderer';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if ($methodReflection->getDeclaringClass()->getName() !== Form::class) {
			return null;
		}

		$receiver = $scope->getType($methodCall->var);
		$forms = $receiver instanceof UnionType ? $receiver->getTypes() : [$receiver];
		$shapes = [];
		foreach ($forms as $form) {
			if (!$form instanceof FormShapeType) {
				$shapes = [];

				break;
			}

			$class = $form->getClassReflection();
			if (
				$class === null
				|| $class->getNativeMethod('getRenderer')->getDeclaringClass()->getName() !== Form::class
			) {
				return null;
			}

			$shapes[] = $form->getFormShape();
		}

		if ($shapes === []) {
			$shape = $this->model->trackDependencies(
				$scope,
				fn (): ?FormShape => $this->model->resolveFormShapeFromExpression($methodCall->var, $scope),
			);
			$shapes = $shape === null ? [] : [$shape];
		}

		$renderers = [];
		foreach ($shapes as $shape) {
			$renderer = $shape->getRenderer();
			if ($renderer === null) {
				return null;
			}

			$renderers[] = $renderer;
		}

		return $renderers === [] ? null : TypeCombinator::union(...$renderers);
	}

}
