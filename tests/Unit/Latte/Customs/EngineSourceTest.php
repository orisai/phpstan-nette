<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs;

use OriPhpstan\Nette\Latte\Customs\EngineSource;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_change_key_case;

final class EngineSourceTest extends BaseTestCase
{

	public function testAContainerLoaderThatThrowsOrReturnsNoContainerGivesNoEngine(): void
	{
		self::assertNull((new EngineSource(__DIR__ . '/Fixtures/container-loader-throwing.php', null))->resolve());
		self::assertNull((new EngineSource(__DIR__ . '/Fixtures/container-loader-scalar.php', null))->resolve());
	}

	public function testTheFirstContainerGivingAnEngineIsUsed(): void
	{
		$engine = (new EngineSource(__DIR__ . '/Fixtures/container-loader-failing.php', null))->resolve();

		self::assertNotNull($engine);
		self::assertArrayHasKey('fixturefilter', array_change_key_case($engine->getFilters()));
	}

}
