<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Type;

use Nette\DI\Container;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function in_array;

final class GetParametersReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	private ConfigurationGuard $guard;

	private MultiContainerRegistry $registry;

	public function __construct(ConfigurationGuard $guard, MultiContainerRegistry $registry)
	{
		$this->guard = $guard;
		$this->registry = $registry;
	}

	public function getClass(): string
	{
		return Container::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		return in_array($methodReflection->getName(), ['getParameters', 'getParameter'], true);
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if (!$this->registry->isActive()) {
			return null;
		}

		$resolution = $this->registry->resolveProfiles($scope->getType($methodCall->var), $scope);
		if ($resolution === null) {
			return null;
		}

		$parameters = $this->registry->getMergedParametersType($resolution->getProfiles(), $scope);
		if ($methodReflection->getName() === 'getParameters') {
			return $parameters;
		}

		// getParameter() (nette/di 3.1.10+): a key the compiled parameters hold, else a dynamic parameter the
		// container computes on the first read, or none, which throws.
		$key = $methodCall->getArgs()[0]->value ?? null;
		if ($key === null) {
			return null;
		}

		$keyType = $scope->getType($key);
		if ($keyType->getConstantScalarValues() === [] || $parameters->hasOffsetValueType($keyType)->no()) {
			return null;
		}

		$types = [];
		foreach ($keyType->getConstantScalarTypes() as $constant) {
			if ($parameters->hasOffsetValueType($constant)->no()) {
				return null;
			}

			$types[] = $parameters->getOffsetValueType($constant);
		}

		return TypeCombinator::union(...$types);
	}

}
