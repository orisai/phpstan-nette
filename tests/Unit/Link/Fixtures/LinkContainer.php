<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\PresenterFactory;
use Nette\DI\Container;
use function method_exists;

final class LinkContainer extends Container
{

	private PresenterFactory $factory;

	/**
	 * @param array<string, string> $aliases
	 */
	public function __construct(string $mapping, array $aliases = [])
	{
		parent::__construct();
		$this->factory = new PresenterFactory();
		$this->factory->setMapping(['*' => $mapping]);
		if ($aliases !== [] && method_exists($this->factory, 'setAliases')) {
			$this->factory->setAliases($aliases);
		}
	}

	public function getByType(string $type, bool $throw = true): ?object
	{
		return $this->factory instanceof $type ? $this->factory : null;
	}

}
