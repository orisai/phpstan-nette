<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use Nette\DI\Container;
use function method_exists;

final class LinkContainer extends Container
{

	private IPresenterFactory $factory;

	/**
	 * @param string|IPresenterFactory $mapping
	 * @param array<string, string> $aliases
	 */
	public function __construct($mapping, array $aliases = [])
	{
		parent::__construct();
		if ($mapping instanceof IPresenterFactory) {
			$this->factory = $mapping;

			return;
		}

		$factory = new PresenterFactory();
		$factory->setMapping(['*' => $mapping]);
		if ($aliases !== [] && method_exists($factory, 'setAliases')) {
			$factory->setAliases($aliases);
		}

		$this->factory = $factory;
	}

	public function getByType(string $type, bool $throw = true): ?object
	{
		return $this->factory instanceof $type ? $this->factory : null;
	}

}
