<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function str_replace;
use const PHP_BINARY;

/**
 * The union of the types a template's include sites pass reaches PHPStan's type checker, the type quoted in an
 * impossible-type message.
 *
 * @group latte2
 */
final class IncludeSitesUnionReachesTheEngineTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	public function testTwoSitesPassingDifferentTypesGiveTheirUnion(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write($srcDir . '/target.latte', "{if is_object(\$x)}\n\t{\$x}\n{/if}\n");
			FileSystem::write($srcDir . '/stringSite.latte', "{include 'target.latte', x: 'a-literal'}\n");
			FileSystem::write($srcDir . '/intSite.latte', "{include 'target.latte', x: 5}\n");

			$output = $this->spawn($projectRoot, $srcDir, $scratch . '/pstmp');

			self::assertStringContainsString(
				"Call to function is_object() with 5|'a-literal' will always evaluate to false.",
				$output,
				$output,
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * A warm second run on the same cache adding a new include site sees the type it passes, though the target's bytes
	 * did not change.
	 */
	public function testWarmSecondRunWithANewlyAddedSiteJoinsItsType(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$tmpDir = $scratch . '/pstmp';

		try {
			FileSystem::write($srcDir . '/target.latte', "{if is_object(\$x)}\n\t{\$x}\n{/if}\n");
			FileSystem::write($srcDir . '/stringSite.latte', "{include 'target.latte', x: 'a-literal'}\n");

			$firstRun = $this->spawn($projectRoot, $srcDir, $tmpDir);
			self::assertStringContainsString(
				"Call to function is_object() with 'a-literal' will always evaluate to false.",
				$firstRun,
				$firstRun,
			);

			// target.latte's own bytes are untouched; only the edge topology (a new includer)
			// changes, exactly like a converging site-scope store adds coverage without any
			// individual target file's source changing.
			FileSystem::write($srcDir . '/intSite.latte', "{include 'target.latte', x: 5}\n");

			$secondRun = $this->spawn($projectRoot, $srcDir, $tmpDir);
			self::assertStringContainsString(
				"Call to function is_object() with 5|'a-literal' will always evaluate to false.",
				$secondRun,
				'the new site must be joined on a warm run reusing the cache of run 1, never degraded to mixed by a stale'
				. " reflection cache: $secondRun",
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	private function spawn(string $projectRoot, string $srcDir, string $tmpDir): string
	{
		$isolated = LattePhpstanConfig::create(self::REAL_CONFIG_PATH, [$srcDir], $tmpDir);

		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				'-c',
				$isolated->getConfigPath(),
			],
			$projectRoot,
		);
		$process->setTimeout(120.0);
		$process->run();

		return str_replace($projectRoot . '/', '', $process->getOutput());
	}

	private function createScratchDir(): string
	{
		$dir = TempDirectory::inProject('latte-multicontext-engine-test');
		FileSystem::createDir($dir);

		return $dir;
	}

}
