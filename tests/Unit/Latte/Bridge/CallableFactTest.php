<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class CallableFactTest extends TestCase
{

	use VersionGroupGate;

	public function testMergingAFactWithItselfRepeatedlyKeepsEachSiteOnce(): void
	{
		$fact = new CallableFact('money', CallableFact::KIND_FUNCTION, 'strrev', false, Certainty::HAPPENS, [
			['file' => 'b.php', 'line' => 7],
			['file' => 'a.php', 'line' => 3],
		]);

		$merged = $fact;
		for ($i = 0; $i < 40; $i++) {
			$merged = $merged->mergedWith($merged);
		}

		self::assertSame(
			[
				['file' => 'a.php', 'line' => 3],
				['file' => 'b.php', 'line' => 7],
			],
			$merged->getSites(),
		);
	}

}
