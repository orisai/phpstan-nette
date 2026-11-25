<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages;

use OriPhpstan\Nette\Support\ComponentModelPackages;
use function dirname;

final class FixturePackages
{

	public static function create(): ComponentModelPackages
	{
		return ComponentModelPackages::fromInstalledJson(
			dirname(__DIR__, 4) . '/Fixtures/Component/Packages/composer/installed.json',
		);
	}

}
