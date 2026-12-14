<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Application\UI\Component as UiComponent;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;

/**
 * getValues() of a component tagged as a wizard: the steps' values indexed by step number; only tagged wizards are
 * shaped, every other component keeps its native return type.
 */
final class WizardGetValuesDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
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
		return UiComponent::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		return $methodReflection->getName() === 'getValues';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		return $this->model->trackDependencies(
			$scope,
			fn (): ?Type => $this->getTypeFromMethodCallUntracked($methodCall, $scope),
		);
	}

	private function getTypeFromMethodCallUntracked(
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		return $this->model->resolveWizardValuesType($methodCall->var, $scope);
	}

}
