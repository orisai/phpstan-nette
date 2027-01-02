<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Nette\Application\IPresenterFactory;
use Nette\DI\Container;
use OriPhpstan\Nette\Support\ContainerServices;
use OriPhpstan\Nette\Support\MissingContainerService;
use PHPStan\Reflection\ReflectionProvider;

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
	 * @throws MissingContainerService
	 */
	public function ofContainer(Container $container): PresenterNames
	{
		return new PresenterNames(
			ContainerServices::get($container, IPresenterFactory::class),
			$this->lookup,
			$this->namings,
		);
	}

}
