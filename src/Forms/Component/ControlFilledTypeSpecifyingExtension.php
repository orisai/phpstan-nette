<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Controls\BaseControl;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\ControlClassValues;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\MethodTypeSpecifyingExtension;
use PHPStan\Type\NeverType;
use PHPStan\Type\TypeCombinator;

// Inside `if ($control->isFilled())` the control's getValue() is none of the values isFilled() is false for, by the
// class declaring it (ControlClassValues). The call itself is the root of the narrowing, so the impossible-check rules
// never take a check as always true; isRequired() narrows nothing: a required control outside the validation scope of
// the button submitting the form, or disabled, is empty in a validated context too (ControlClassValuesRuntimeParityTest).
final class ControlFilledTypeSpecifyingExtension implements MethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private TypeSpecifier $typeSpecifier;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$this->guard = $guard;
		$this->enabled = $enabled;
	}

	public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
	{
		$this->typeSpecifier = $typeSpecifier;
	}

	public function getClass(): string
	{
		return BaseControl::class;
	}

	public function isMethodSupported(
		MethodReflection $methodReflection,
		MethodCall $node,
		TypeSpecifierContext $context
	): bool
	{
		$this->guard->validate();

		return $this->enabled
			&& $context->truthy()
			&& !$context->falsey()
			&& !$node->isPartialFunctionApplication()
			&& $node->getArgs() === []
			&& $methodReflection->getName() === 'isFilled';
	}

	public function specifyTypes(
		MethodReflection $methodReflection,
		MethodCall $node,
		Scope $scope,
		TypeSpecifierContext $context
	): SpecifiedTypes
	{
		$receiver = $scope->getType($node->var);
		$classes = $receiver->isObject()->yes() ? $receiver->getObjectClassReflections() : [];
		$empty = null;
		foreach ($classes as $class) {
			$classEmpty = ControlClassValues::emptyType($class);
			if ($classEmpty === null) {
				return new SpecifiedTypes();
			}

			$empty = $empty === null ? $classEmpty : TypeCombinator::intersect($empty, $classEmpty);
		}

		if ($empty === null || $empty instanceof NeverType) {
			return new SpecifiedTypes();
		}

		$read = new MethodCall($node->var, new Identifier('getValue'));
		$filled = TypeCombinator::remove($scope->getType($read), $empty);

		return $this->typeSpecifier->create($read, $filled, TypeSpecifierContext::createTrue(), $scope)
			->setRootExpr($node);
	}

}
