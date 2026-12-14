<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Reflection;

use PHPStan\BetterReflection\SourceLocator\Type\SourceLocator;
use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\BetterReflection\BetterReflectionSourceLocatorFactory;
use PHPStan\Testing\TestCaseSourceLocatorFactory;

/** Builds the locator betterReflectionSourceLocator! wraps: the test one under PHPStan's test harness. */
final class InnerSourceLocatorFactory
{

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	public function create(): SourceLocator
	{
		$testFactories = $this->container->findServiceNamesByType(TestCaseSourceLocatorFactory::class);
		if ($testFactories !== []) {
			$factory = $this->container->getService($testFactories[0]);
			if ($factory instanceof TestCaseSourceLocatorFactory) {
				return $factory->create();
			}
		}

		return $this->container->getByType(BetterReflectionSourceLocatorFactory::class)->create();
	}

}
