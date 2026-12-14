<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function count;
use function dirname;
use function explode;
use function glob;
use function implode;
use function preg_match;
use function preg_replace;
use function rtrim;
use function sort;
use function str_replace;
use function strpos;
use const PHP_BINARY;
use const SORT_STRING;

/**
 * Repeated warm runs on a depth-3 include chain converge within depth+1 runs, the fixpoint being two identical slice
 * directory snapshots.
 *
 * @group latte2
 */
final class NarrowingConvergenceTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	/** Two edges (A->B, B->C): the bound is depth+1 counting the initial file, 3 nodes -> 4. */
	private const MAX_RUNS = 4;

	public function testDepthThreeChainConvergesWithinDepthPlusOneWarmRunsWithShrinkingReanalysis(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$relSrc = str_replace($projectRoot . '/', '', $srcDir);
		$storeDir = $srcDir . '/sitescope';
		$tmpDir = $scratch . '/pstmp';

		try {
			$this->writeChainFixture($srcDir);

			// Slices seeded empty: the target->slice dependency edge must exist BEFORE any capture
			// can propagate through it.
			SiteScopeStore::bootstrap($storeDir, [
				"$relSrc/A.latte",
				"$relSrc/B.latte",
				"$relSrc/C.latte",
			]);

			$previousSnapshot = null;
			$warmReanalysisCounts = [];
			$lastOutput = null;
			$convergedAtRun = null;

			for ($run = 1; $run <= self::MAX_RUNS; $run++) {
				$before = $this->snapshotStore($storeDir);
				$result = $this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
				$lastOutput = $result['output'];

				self::assertSame(
					$this->snapshotStore($storeDir) !== $before,
					strpos($result['output'], 'The Latte narrowing store changed for ') !== false,
					'a run reports narrowingStoreChanged exactly when it rewrote the store: ' . $result['output'],
				);

				if ($run > 1) {
					$warmReanalysisCounts[] = $this->reanalysisCount($result['diagnostics']);
				}

				$snapshot = $this->snapshotStore($storeDir);
				if ($previousSnapshot !== null && $snapshot === $previousSnapshot) {
					$convergedAtRun = $run;

					break;
				}

				$previousSnapshot = $snapshot;
			}

			self::assertNotNull(
				$convergedAtRun,
				'slice directory must reach byte-stability (two consecutive identical plain warm '
				. 'runs) within the depth+1 bound of ' . self::MAX_RUNS . ' runs; reanalysis counts '
				. 'observed: ' . implode(', ', $warmReanalysisCounts),
			);

			self::assertSame(
				"(no errors)\n",
				$lastOutput,
				'the converged, fully-narrowed state must show zero errors - $x narrows to non-null '
				. 'Exception through both hops: ' . $lastOutput,
			);

			// One more plain warm run after the declared convergence point: proves the slice dir
			// and the result are durably stable, never a one-off fluke, and gives the fully-settled
			// "0 files will be reanalysed" confirmation that results stay identical thereafter.
			$confirmRun = $this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
			$warmReanalysisCounts[] = $this->reanalysisCount($confirmRun['diagnostics']);

			self::assertSame(
				$lastOutput,
				$confirmRun['output'],
				'one more plain warm run after convergence must produce a byte-identical result',
			);
			self::assertSame(
				$previousSnapshot,
				$this->snapshotStore($storeDir),
				'one more plain warm run after convergence must leave the slice directory byte-identical',
			);

			// Reanalysis counts must never grow across the warm-run sequence, and the sequence
			// must genuinely shrink (not stay flat at zero, which would mean the chain never
			// narrowed anything in the first place) all the way down to the confirmed fixpoint.
			for ($i = 1; $i < count($warmReanalysisCounts); $i++) {
				self::assertLessThanOrEqual(
					$warmReanalysisCounts[$i - 1],
					$warmReanalysisCounts[$i],
					'reanalysis counts must shrink (never grow) across the warm-run sequence: '
					. implode(', ', $warmReanalysisCounts),
				);
			}

			self::assertGreaterThan(
				0,
				$warmReanalysisCounts[0],
				'the first warm run must show genuine (nonzero) reanalysis - otherwise this fixture '
				. 'never exercised the propagation mechanism at all',
			);
			self::assertSame(
				0,
				$warmReanalysisCounts[count($warmReanalysisCounts) - 1],
				'the confirming run must show zero reanalysis - the true, settled fixpoint: '
				. implode(', ', $warmReanalysisCounts),
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * Narrowing that depends on the previous hop's capture travels one include per run: three edges change the store on
	 * three runs, the fourth writes nothing.
	 */
	public function testAnArgumentChainSettlesOneIncludePerRun(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$relSrc = str_replace($projectRoot . '/', '', $srcDir);
		$storeDir = $srcDir . '/sitescope';
		$tmpDir = $scratch . '/pstmp';

		try {
			FileSystem::write(
				$srcDir . '/A.latte',
				"{varType Exception|null \$x}\n{if \$x !== null}\n\t{include 'B.latte', e: \$x}\n{/if}\n",
			);
			FileSystem::write($srcDir . '/B.latte', "{include 'C.latte', m: \$e->getMessage()}\n");
			FileSystem::write($srcDir . '/C.latte', "{include 'D.latte', n: strlen(\$m)}\n");
			FileSystem::write($srcDir . '/D.latte', "{\$n + 1}\n");
			SiteScopeStore::bootstrap(
				$storeDir,
				["$relSrc/A.latte", "$relSrc/B.latte", "$relSrc/C.latte", "$relSrc/D.latte"],
			);

			$changes = [];
			$previous = $this->snapshotStore($storeDir);
			for ($run = 1; $run <= 6; $run++) {
				$result = $this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
				$snapshot = $this->snapshotStore($storeDir);
				preg_match('~changed for (\d+) including~', $result['output'], $match);
				$changes[] = $snapshot === $previous ? 'none' : ($match[1] ?? '?');
				if ($snapshot === $previous) {
					self::assertSame("(no errors)\n", $result['output']);

					break;
				}

				$previous = $snapshot;
			}

			self::assertSame(['3', '2', '1', 'none'], $changes);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * A depth-3 chain narrowing $x from Exception|null to Exception over both hops; C reports the method call until
	 * both hops contributed.
	 */
	private function writeChainFixture(string $srcDir): void
	{
		FileSystem::write(
			$srcDir . '/A.latte',
			"{varType Exception|null \$x}\n{if \$x !== null}\n\t{include 'B.latte'}\n{/if}\n",
		);
		FileSystem::write($srcDir . '/B.latte', "{include 'C.latte'}\n");
		FileSystem::write($srcDir . '/C.latte', "{\$x->getMessage()}\n");
	}

	/**
	 * @return array<string, string>
	 */
	private function snapshotStore(string $storeDir): array
	{
		$snapshot = [];
		$files = glob($storeDir . '/LatteSlice_*.php');
		foreach ($files === false ? [] : $files as $file) {
			$snapshot[$file] = FileSystem::read($file);
		}

		return $snapshot;
	}

	/** The re-analysed file count of a warm run's -vv diagnostic line; a cold run prints none. */
	private function reanalysisCount(string $diagnostics): int
	{
		if (preg_match('/(\d+) files will be reanalysed/', $diagnostics, $m) !== 1) {
			self::fail("expected a warm-run reanalysis diagnostic, found none: $diagnostics");
		}

		return (int) $m[1];
	}

	private function createScratchDir(): string
	{
		$dir = TempDirectory::inProject('latte-narrowing-convergence-test');
		FileSystem::createDir($dir);

		return $dir;
	}

	/**
	 * @return array{output: string, diagnostics: string}
	 */
	private function spawn(string $projectRoot, string $srcDir, string $tmpDir, string $storeDir): array
	{
		$isolated = LattePhpstanConfig::create(
			self::REAL_CONFIG_PATH,
			[$srcDir],
			$tmpDir,
			['orisai.nette.latte.narrowing.storePath' => $storeDir],
		);

		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				'-vv',
				'-c',
				$isolated->getConfigPath(),
			],
			$projectRoot,
		);
		$process->run();

		$rawOutput = preg_replace('/ \[identifier=[^\]]+\]$/m', '', $process->getOutput());

		return [
			'output' => $this->normalize($rawOutput ?? $process->getOutput(), $projectRoot),
			'diagnostics' => $process->getErrorOutput(),
		];
	}

	private function normalize(string $raw, string $projectRoot): string
	{
		$lines = [];
		foreach (explode("\n", str_replace($projectRoot . '/', '', $raw)) as $line) {
			$line = rtrim($line);
			if ($line !== '') {
				$lines[] = $line;
			}
		}

		if ($lines === []) {
			return "(no errors)\n";
		}

		sort($lines, SORT_STRING);

		return implode("\n", $lines) . "\n";
	}

}
