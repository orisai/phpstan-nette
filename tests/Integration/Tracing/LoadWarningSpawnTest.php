<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SplitRuns;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function dirname;
use function implode;

/**
 * What PHP warns of while the analysis loads a template class is no finding, in the run loading it neither.
 */
final class LoadWarningSpawnTest extends BaseTestCase
{

	public function testAWarningOfLoadingIsNoFindingOfAnyRun(): void
	{
		$tmpDir = TempDirectory::path('load-warning');
		$runs = new SplitRuns(
			dirname(__DIR__) . '/Component/Tree/Narrowing/narrowing.neon',
			[
				__DIR__ . '/Fixtures/LoadWarning/WarningControl.php',
				__DIR__ . '/Fixtures/LoadWarning/WarningTemplate.php',
				__DIR__ . '/Fixtures/LoadWarning/warning.latte',
			],
			$tmpDir,
			[
				'fileExtensions' => ['php', 'latte'],
				'orisai.nette.latte.enabled' => true,
				'orisai.nette.latte.discovery.enabled' => true,
				'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
			],
		);

		$first = $runs->dealt(2, 1);
		self::assertStringContainsString('Undefined variable: $absent', implode("\n", $first));
		self::assertStringNotContainsString('a warning of loading', implode("\n", $first));
		self::assertSame($first, $runs->dealt(2, 1));
		self::assertSame($first, $runs->inOneProcess());
	}

}
