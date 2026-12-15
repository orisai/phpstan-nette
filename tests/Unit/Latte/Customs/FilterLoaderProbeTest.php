<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs;

use LogicException;
use OriPhpstan\Nette\Latte\Customs\FilterLoaderProbe;
use OriPhpstan\Nette\Latte\Customs\FilterNameScan;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class FilterLoaderProbeTest extends BaseTestCase
{

	public function testALoaderThatThrowsKnowsNoFilter(): void
	{
		$calls = 0;
		$probe = new FilterLoaderProbe(static function (string $name) use (&$calls): void {
			$calls++;

			throw new LogicException('The loader fails for ' . $name . '.');
		}, false);

		self::assertNull($probe->resolve('upper'));
		self::assertNull($probe->resolve('upper'));
		self::assertSame(1, $calls);
	}

	public function testAnUnreadableTemplateNamesNoFilter(): void
	{
		self::assertSame([], FilterNameScan::scan([__DIR__ . '/Fixtures/missing.latte']));
	}

}
