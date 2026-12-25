<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Form as NetteForm;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\MethodTypeSpecifyingExtension;
use function in_array;

/**
 * Narrows the form to a validated FormShapeType in the truthy branch of `$form->isValid()` or `$form->isSuccess()`,
 * where getValues() projects the filled shape.
 */
final class FormValidatedTypeSpecifyingExtension implements MethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	private TypeSpecifier $typeSpecifier;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// Validated on first use: PHPStan builds extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
	{
		$this->typeSpecifier = $typeSpecifier;
	}

	public function getClass(): string
	{
		return NetteForm::class;
	}

	public function isMethodSupported(
		MethodReflection $methodReflection,
		MethodCall $node,
		TypeSpecifierContext $context
	): bool
	{
		$this->guard->validate();

		return $this->enabled
			&& ($context->truthy() || $context->falsey())
			&& !$node->isPartialFunctionApplication()
			&& in_array($methodReflection->getName(), ['isValid', 'isSuccess', 'hasErrors'], true);
	}

	public function specifyTypes(
		MethodReflection $methodReflection,
		MethodCall $node,
		Scope $scope,
		TypeSpecifierContext $context
	): SpecifiedTypes
	{
		$method = $methodReflection->getName();
		$hasErrors = $method === 'hasErrors' ? $context->truthy() : $context->falsey();
		if ($hasErrors && $method === 'isSuccess') {
			// isSuccess() is false for a form not submitted as well
			return new SpecifiedTypes();
		}

		$validity = $this->typeSpecifier->create(
			self::hasErrorsOf($node->var),
			new ConstantBooleanType($hasErrors),
			TypeSpecifierContext::createTruthy(),
			$scope,
		);
		if ($hasErrors) {
			return $validity;
		}

		return $this->model->trackDependencies(
			$scope,
			fn (): SpecifiedTypes => $this->specifyTypesUntracked($node, $scope),
		)->unionWith($validity);
	}

	/**
	 * What a condition on the form's validity proves, remembered as the value of `$form->hasErrors()`: false where
	 * `isValid()`, `isSuccess()` or `!hasErrors()` holds, true where `!isValid()` or `hasErrors()` does.
	 */
	public static function hasErrorsOf(Expr $form): MethodCall
	{
		return new MethodCall($form, new Identifier('hasErrors'));
	}

	private function specifyTypesUntracked(MethodCall $node, Scope $scope): SpecifiedTypes
	{
		$shape = $this->model->resolveFormShapeFromExpression($node->var, $scope);
		if ($shape === null) {
			return new SpecifiedTypes();
		}

		$className = $shape->getClassName();
		if ($className === null) {
			return new SpecifiedTypes();
		}

		$form = $scope->getType($node->var);
		$validated = $form instanceof FormShapeType
			? $form->with($className, $shape, true)
			: new FormShapeType($className, $shape, true, FormShapeType::isPositionalIn($form));

		return $this->typeSpecifier->create($node->var, $validated, TypeSpecifierContext::createTruthy(), $scope);
	}

}
