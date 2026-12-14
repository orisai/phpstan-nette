<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Attachment;

use Nette\ComponentModel\Component;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Removes the declared null of a parent accessor at each call site where `$throw` reads as true or is absent, as the
 * accessor throws there instead of answering null.
 */
final class ParentAccessorReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		// PHPStan builds type extensions before the reflection provider knows the analysed paths: validate on use.
		$this->guard = $guard;
		$this->enabled = $enabled;
	}

	public function getClass(): string
	{
		return Component::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		if (!$this->enabled) {
			return false;
		}

		$name = $methodReflection->getName();

		// phpstan-nette's own extension answers lookup() of the same class unconditionally: standing aside keeps the
		// result independent of the registration order.
		if ($name === ParentAccessors::LOOKUP) {
			return false;
		}

		return ParentAccessors::isThrowingAccessor($methodReflection->getDeclaringClass()->getName(), $name);
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if (!ThrowingAccessorCall::throwsWhenDetached($methodReflection, $methodCall, $scope)) {
			return null;
		}

		$declared = ParametersAcceptorSelector::selectFromArgs(
			$scope,
			$methodCall->getArgs(),
			$methodReflection->getVariants(),
		)->getReturnType();

		return TypeCombinator::removeNull($declared);
	}

}
