<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Support;

use OriPhpstan\Trace\Support\RerunValueExtension;
use Tests\OriPhpstan\Trace\Toolkit\BaseTestCase;

final class RerunValueExtensionTest extends BaseTestCase
{

	public function testOneRunAgreesWithItselfAndNeverWithAnother(): void
	{
		$run = new RerunValueExtension();

		self::assertSame($run->getValue('rule'), $run->getValue('other rule'));
		self::assertNotSame($run->getValue('rule'), (new RerunValueExtension())->getValue('rule'));
		self::assertSame('rule', $run->keyFromResultCache($run->keyToResultCache('rule')));
	}

}
