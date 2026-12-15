<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

use Latte\Engine;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\DI\Container;

final class FixturePlainEngineContainer extends Container
{

	public function getByType(string $type, bool $throw = true): ?object
	{
		$factory = new class implements LatteFactory {

			public function create(?Control $control = null): Engine
			{
				$engine = new Engine();
				$engine->addFilter('fixtureFilter', static fn (string $s): string => $s);

				return $engine;
			}

		};

		return $factory instanceof $type ? $factory : null;
	}

}
