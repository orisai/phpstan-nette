<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\LoopAddReads;

/**
 * The loop reads `LoopAddReads` answers, run on the installed line.
 */
final class LoopReadRuntimeParityTest extends TestCase
{

	use VersionGroupGate;

	public function testANameNoRoundAddsIsMissingInTheFirstRound(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'d'");
		(new LoopAddReads())->neverAdded(true);
	}

	public function testANameAnEarlierRoundAddsIsThereInALaterOne(): void
	{
		$fixtures = new LoopAddReads();
		$fixtures->forAddsInTheFirstRound();
		$fixtures->foreachAddsAfterTheRead([]);
		$fixtures->whileAddsByAFlag(false);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'a'");
		$fixtures->foreachAddsAfterTheRead([1]);
	}

}
