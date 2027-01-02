<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Nette\Application\IPresenterFactory;
use Nette\DI\Container;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;

/**
 * Gives the presenter names of a container: its presenter factory and the namings the project registers.
 */
final class PresenterNamesFactory
{

	private PresenterClassLookup $lookup;

	/** @var iterable<PresenterNaming> */
	private iterable $namings;

	/**
	 * @param iterable<PresenterNaming> $namings
	 */
	public function __construct(ReflectionProvider $reflectionProvider, iterable $namings = [])
	{
		$this->lookup = new PresenterClassLookup($reflectionProvider);
		$this->namings = $namings;
	}

	/**
	 * @return PresenterNames|null null where the container has no presenter factory
	 */
	public function ofContainer(Container $container): ?PresenterNames
	{
		try {
			$factory = $container->getByType(IPresenterFactory::class, false);
		} catch (Throwable $e) {
			return null;
		}

		return $factory === null ? null : new PresenterNames($factory, $this->lookup, $this->namings);
	}

}
