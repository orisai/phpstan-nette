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
 * Each per-context clone of a template's main method reaches PHPStan's type checker with its own type, the type quoted
 * in an impossible-type message.
 *
 * @group latte2
 */
final class MultiContextClonesReachTheEngineTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	public function testTwoContextsWithDifferentTypesForTheSameParamAreEachHonoredDistinctly(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write($srcDir . '/target.latte', "{if is_object(\$x)}\n\t{\$x}\n{/if}\n");
			FileSystem::write($srcDir . '/stringSite.latte', "{include 'target.latte', x: 'a-literal'}\n");
			FileSystem::write($srcDir . '/intSite.latte', "{include 'target.latte', x: 5}\n");

			$output = $this->spawn($projectRoot, $srcDir, $scratch . '/pstmp');

			// Each context's OWN param type shows up in the is_object() message: string's clone
			// sees $x as string, int's clone sees it as int - neither is ever an object, so both
			// are genuine, distinct, non-ignorable impossibleType hits. An engine that only
			// honors one clone (ctx0) would show exactly one of these two lines, not both.
			self::assertStringContainsString(
				'Call to function is_object() with string will always evaluate to false.',
				$output,
				"the string-typed context's clone must have its own captured type honored: $output",
			);
			self::assertStringContainsString(
				'Call to function is_object() with int will always evaluate to false.',
				$output,
				"the int-typed context's clone must have its own captured type honored: $output",
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * A warm second run on the same cache adding a new includer context sees that context's own type, though the
	 * target's bytes did not change.
	 */
	public function testWarmSecondRunWithANewlyAddedContextStillHonorsItsOwnType(): void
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
				'Call to function is_object() with string will always evaluate to false.',
				$firstRun,
				"run 1's sole context must be honored before run 2 adds a second one: $firstRun",
			);

			// target.latte's own bytes are untouched; only the edge topology (a new includer)
			// changes, exactly like a converging site-scope store adds coverage without any
			// individual target file's source changing.
			FileSystem::write($srcDir . '/intSite.latte', "{include 'target.latte', x: 5}\n");

			$secondRun = $this->spawn($projectRoot, $srcDir, $tmpDir);
			self::assertStringContainsString(
				'Call to function is_object() with string will always evaluate to false.',
				$secondRun,
				"the pre-existing context must stay live on the warm run: $secondRun",
			);
			self::assertStringContainsString(
				'Call to function is_object() with int will always evaluate to false.',
				$secondRun,
				'the newly-added context must be honored on a WARM run reusing run 1\'s cache '
				. "directory, never silently degraded to mixed by a stale reflection cache: $secondRun",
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
