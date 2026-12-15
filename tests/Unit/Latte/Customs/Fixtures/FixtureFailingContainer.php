<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

use Latte\Engine;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\DI\Container;

final class FixtureFailingContainer extends Container
{

	private bool $lookupFails;

	public function __construct(bool $lookupFails)
	{
		parent::__construct();
		$this->lookupFails = $lookupFails;
	}

	public function getByType(string $type, bool $throw = true): ?object
	{
		if ($this->lookupFails) {
			throw new LogicException('The container cannot be read.');
		}

		$factory = new class implements LatteFactory {

			public function create(?Control $control = null): Engine
			{
				throw new LogicException('The engine cannot be created.');
			}

		};

		return $factory instanceof $type ? $factory : null;
	}

}
