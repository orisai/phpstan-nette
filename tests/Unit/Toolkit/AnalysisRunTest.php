<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Toolkit;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class AnalysisRunTest extends BaseTestCase
{

	/** A loaded machine makes the restore take over 5 s, which PHPStan then reports with its duration. */
	public function testARestoreIsReadWhetherOrNotItsDurationIsReported(): void
	{
		$fast = new AnalysisRun([], "Result cache restored. 2 files will be reanalysed.\n");
		self::assertTrue($fast->isCacheRestored());
		self::assertSame(2, $fast->getReanalysedFiles());

		$slow = new AnalysisRun([], "Result cache restored in 7.2 seconds. 1 file will be reanalysed.\n");
		self::assertTrue($slow->isCacheRestored());
		self::assertSame(1, $slow->getReanalysedFiles());

		self::assertFalse((new AnalysisRun([], "Result cache not used.\n"))->isCacheRestored());
	}

}
