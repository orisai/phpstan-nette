<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures;

use Nette\DI\Container;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tests\OriPhpstan\Nette\Toolkit\TemplateFactories;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureBridgeLatteFactory;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsUserService;

/** A template factory with the user and the HTTP request wired and no template class of its own configured. */
final class FixtureUserWiredContainer extends Container
{

	public function getByType(string $type, bool $throw = true): ?object
	{
		$factory = TemplateFactories::create(
			new FixtureBridgeLatteFactory(),
			new Request(new UrlScript('http://example.com/')),
			new FactoryVarsUserService(),
		);

		return $factory instanceof $type ? $factory : null;
	}

}
