<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_merge;
use function array_shift;
use function ucfirst;

/**
 * The exceptions the factories of the component model declare, which a read creating the child throws.
 */
final class FactoryThrows
{

	private const FACTORY_PREFIX = 'createComponent';

	private function __construct()
	{
	}

	/**
	 * What the factories of the components a path leads through declare to throw.
	 *
	 * @param list<ClassReflection> $containers the classes the path starts at
	 * @return array{array<string, Type>, list<ClassReflection>} `Class::method()` => the declared exceptions, and the
	 *   classes the last factories declare to return
	 */
	public static function of(array $containers, string $path, Scope $scope): array
	{
		$throws = [];
		$segments = ComponentPath::split($path);
		while ($segments !== []) {
			$segment = array_shift($segments);
			$created = [];
			foreach ($containers as $container) {
				$factory = self::factoryOf($container, $segment, $scope);
				if ($factory === null) {
					continue;
				}

				$declared = $factory->getThrowType();
				if ($declared !== null && !$declared->isVoid()->yes()) {
					$throws[$factory->getDeclaringClass()->getDisplayName() . '::' . $factory->getName() . '()'] = $declared;
				}

				foreach ($factory->getVariants() as $variant) {
					$created = array_merge(
						$created,
						TypeCombinator::removeNull($variant->getReturnType())->getObjectClassReflections(),
					);
				}
			}

			$containers = $created;
		}

		return [$throws, $containers];
	}

	private static function factoryOf(
		ClassReflection $container,
		string $name,
		Scope $scope
	): ?ExtendedMethodReflection
	{
		if (!$container->is(Container::class)) {
			return null;
		}

		$factoryName = self::FACTORY_PREFIX . ucfirst($name);
		if (ucfirst($name) !== $name && $container->hasNativeMethod($factoryName)) {
			$factory = $container->getMethod($factoryName, $scope);
			if ($factory->getName() === $factoryName) {
				return $factory;
			}
		}

		$general = $container->getMethod(self::FACTORY_PREFIX, $scope);

		return $general->getDeclaringClass()->getName() === Container::class ? null : $general;
	}

}
