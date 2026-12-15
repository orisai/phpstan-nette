<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs;

use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_change_key_case;

final class HarvestedCustomsTest extends BaseTestCase
{

	private const EngineLoaderFile = __DIR__ . '/Fixtures/engine-loader-callable-shapes.php';

	public function testAnInvokableFilterIsHarvested(): void
	{
		$harvested = $this->harvest();

		self::assertArrayHasKey('invokable', array_change_key_case($harvested->getFilters()));
		self::assertSame($harvested->getSaltHash(), $this->harvest()->getSaltHash());
		self::assertNotSame(HarvestedCustoms::empty()->getSaltHash(), $harvested->getSaltHash());
	}

	public function testANativeFunctionALoaderAnswersSaltsTheHarvest(): void
	{
		$harvested = $this->harvest();

		self::assertNotSame(
			$harvested->withLoaderFilters([])->getSaltHash(),
			$harvested->withLoaderFilters(['native'])->getSaltHash(),
		);
	}

	private function harvest(): HarvestedCustoms
	{
		return TestAdapter::harvester(new EngineSource(null, self::EngineLoaderFile))->harvest();
	}

}
