<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Type;

use Nette\Bridges\DIPsr\PsrContainer;
use Nette\DI\Container;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function count;

/**
 * PsrContainer::get($id) of nette/di 3.2.7+: $id is a type with exactly one preferred autowired service first, then a
 * service name, and throws otherwise; the wrapped container is any of the profiles.
 */
final class PsrContainerGetReturnTypeExtension implements DynamicMethodReturnTypeExtension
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
		return PsrContainer::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		return $methodReflection->getName() === 'get';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		$args = $methodCall->isPartialFunctionApplication() ? [] : $methodCall->getArgs();
		if (!$this->registry->isActive() || $args === []) {
			return null;
		}

		$resolution = $this->registry->resolveProfiles(new ObjectType(Container::class), $scope);
		$ids = $scope->getType($args[0]->value)->getConstantStrings();
		if ($resolution === null || $ids === []) {
			return null;
		}

		$types = [];
		foreach ($ids as $id) {
			foreach ($resolution->getProfiles() as $profile) {
				$type = $this->serviceType($id->getValue(), $profile, $scope);
				if ($type !== null) {
					$types[] = $type;
				}
			}
		}

		return $types === [] ? null : TypeCombinator::union(...$types);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function serviceType(string $id, string $profile, Scope $scope): ?Type
	{
		$lookup = $this->registry->getTypeLookup($id, [$profile], $scope)[$profile] ?? null;
		$preferred = $lookup !== null ? $lookup->getAutowiredNames() : [];
		if (count($preferred) > 1) {
			return null;
		}

		return $this->registry->getServiceType($preferred[0] ?? $id, true, [$profile], $scope);
	}

}
