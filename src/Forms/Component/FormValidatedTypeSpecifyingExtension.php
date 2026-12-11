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
 * Inside `if ($form->isValid())` / `if ($form->isSuccess())` the form has passed
 * validation, so the truthy branch narrows the form to a validated FormShapeType —
 * a getValues() there then projects the filled (post-validation) shape.
 */
final class FormValidatedTypeSpecifyingExtension implements MethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	private TypeSpecifier $typeSpecifier;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// PHPStan builds type-specifying extensions with the container, before the reflection provider
		// knows the analysed paths (and in the stub validator's container too), so validate on first use.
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
	 * What a condition on the form's validity proves is remembered as the value of `$form->hasErrors()`: false where
	 * `isValid()`, `isSuccess()` or `!hasErrors()` holds, true where `!isValid()` or `hasErrors()` does; a join of the
	 * two forgets it.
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

		$validated = new FormShapeType(
			$className,
			$shape,
			true,
			FormShapeType::isPositionalIn($scope->getType($node->var)),
		);

		return $this->typeSpecifier->create($node->var, $validated, TypeSpecifierContext::createTruthy(), $scope);
	}

}
