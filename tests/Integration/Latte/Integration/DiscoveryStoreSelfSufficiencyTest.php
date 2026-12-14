<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Cache\LatteResultCacheMeta;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function explode;
use function implode;
use function is_array;
use function preg_match;
use function sort;
use function str_replace;
use function strlen;
use function strncmp;
use function strpos;
use function substr;
use function unserialize;
use const PHP_BINARY;

/**
 * A run against an empty discovery store finds exactly what a run against a warm one finds, on the corpus of
 * FactoryProvidedVarsIntegrationTest.
 *
 * @group latte2
 */
final class DiscoveryStoreSelfSufficiencyTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	public function testAnEmptyStoreProducesTheSameFindingsAsAWarmOne(): void
	{
		$this->withCorpus(function (string $projectRoot, string $srcDir, string $storeDir, string $relSrc): void {
			$scratch = dirname($srcDir);

			// Emptied completely, and EXISTING: the aggregate writer returns early on an absent
			// directory, so a run against a directory that was never created is poor for a second,
			// unrelated reason and the two runs would agree at the poor answer. A tmpDir per spawn
			// keeps the result cache, the compile cache and the per-class fact cache from carrying
			// anything between them, so the STORE is the only state the two share.
			FileSystem::createDir($storeDir);

			$cold = $this->spawn($projectRoot, $srcDir, $scratch . '/tmp-cold', $storeDir);
			$warm = $this->spawn($projectRoot, $srcDir, $scratch . '/tmp-warm', $storeDir);

			self::assertSame(
				$warm['findings'],
				$cold['findings'],
				"a run against an empty store must find exactly what a run against a warm one finds\n"
				. 'cold: ' . implode("\n", $cold['findings']) . "\nwarm: " . implode("\n", $warm['findings']),
			);
			// Pins WHICH findings the two runs agree about. Identity alone is satisfiable by two
			// equally poor runs; these two say the agreement is at the RICH answer.
			// 3.2 leaves an unwired $user undefined, so the link shows on the renderer's own $control.
			self::assertNotContains(
				InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
					? "$relSrc/tpl.latte:5 :: Undefined variable: \$control :: variable.undefined"
					: "$relSrc/tpl.latte:1 :: Undefined variable: \$user :: variable.undefined",
				$cold['findings'],
				'the first run must already read the link its own pre-analysis build wrote: '
				. implode("\n", $cold['findings']),
			);
			self::assertContains(
				"$relSrc/tpl.latte:7 :: Undefined variable: \$undefinedVar :: variable.undefined",
				$cold['findings'],
				'the corpus must keep reporting genuinely undefined variables, or identity proves nothing',
			);
		});
	}

	/** The index build never moves the result cache meta hash, from the first run on. */
	public function testTheBuildNeverMovesTheMetaHashAndTheCacheIsRestored(): void
	{
		// A moved meta hash wipes the whole result cache. Run 2 still re-analyses the store files run 1 created; only
		// metaExtensions must stay.
		$this->withCorpus(function (string $projectRoot, string $srcDir, string $storeDir): void {
			$tmpDir = dirname($srcDir) . '/pstmp';

			$this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
			$first = $this->metaHash($tmpDir);

			$second = $this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
			self::assertSame(
				$first,
				$this->metaHash($tmpDir),
				'the run after the one that built the index from nothing must return the identical hash',
			);
			self::assertStringNotContainsString(
				'metaExtensions',
				$second['diagnostics'],
				'no meta extension may be among the reasons a run discards its cache: '
				. $second['diagnostics'],
			);

			for ($run = 3; $run <= 4; $run++) {
				$settled = $this->spawn($projectRoot, $srcDir, $tmpDir, $storeDir);
				self::assertSame($first, $this->metaHash($tmpDir), "run $run must return the identical hash");
				self::assertMatchesRegularExpression(
					AnalysisRun::restoredPattern(0),
					$settled['diagnostics'],
					"an unchanged tree must restore the whole result cache on run $run: " . $settled['diagnostics'],
				);
			}
		});
	}

	/** With the discovery store off, no Latte index build runs. */
	public function testTheDisabledFlagSuppressesTheBuildEntirely(): void
	{
		$this->withCorpus(function (string $projectRoot, string $srcDir, string $storeDir): void {
			$this->spawn($projectRoot, $srcDir, dirname($srcDir) . '/pstmp-off', $storeDir, false);

			self::assertDirectoryDoesNotExist(
				$storeDir,
				'a run with the store disabled must write nothing at all - not even the directory',
			);
		});
	}

	/** The meta hash as the run wrote it into its result cache file. */
	private function metaHash(string $tmpDir): string
	{
		$meta = self::resultCacheMeta($tmpDir . '/resultCache.php');
		$hash = $meta['metaExtensions'][LatteResultCacheMeta::KEY] ?? null;
		self::assertIsString($hash);

		return $hash;
	}

	/**
	 * @param callable(string, string, string, string): void $test
	 */
	private function withCorpus(callable $test): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = TempDirectory::inProject('latte-self-sufficiency-test');
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write(
				$srcDir . '/ScratchFactoryRenderer.php',
				"<?php declare(strict_types = 1);\n\n"
				. "/**\n"
				. " * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template\n"
				. " */\n"
				. "final class ScratchFactoryRenderer extends Nette\\Application\\UI\\Control\n"
				. "{\n\n"
				. "\tpublic function render(): void\n"
				. "\t{\n"
				. "\t\t\$this->template->setFile(__DIR__ . '/tpl.latte');\n"
				. "\t\t\$this->template->render();\n"
				. "\t}\n\n"
				. "}\n",
			);
			FileSystem::write(
				$srcDir . '/tpl.latte',
				"{if \$user === null}u{/if}\n"
				. "{if \$baseUrl === null}b{/if}\n"
				. "{if \$basePath === null}p{/if}\n"
				. "{if \$flashes === []}f{/if}\n"
				. "{if \$control === null}c{/if}\n"
				. "{if \$presenter === null}r{/if}\n"
				. "{\$undefinedVar}\n",
			);

			$test($projectRoot, $srcDir, $srcDir . '/discovery', str_replace($projectRoot . '/', '', $srcDir));
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * Reads the meta section of a result cache file, a PHP array file up to PHPStan 2.2.12 and length-prefixed
	 * serialized frames after.
	 *
	 * @return array<mixed>
	 */
	private static function resultCacheMeta(string $file): array
	{
		$contents = FileSystem::read($file);
		$meta = null;
		if (strncmp($contents, '<?php return;', 13) !== 0) {
			$data = require $file;
			$meta = is_array($data) ? $data['meta'] ?? null : null;
		} else {
			// Each plain frame is a `<name> <length>` line followed directly by that many bytes.
			$offset = (int) strpos($contents, "\n") + 1;
			while ($meta === null && preg_match('~\G(\w+) (\d+)\n~', $contents, $match, 0, $offset) === 1) {
				$offset += strlen($match[0]);
				$frame = (string) substr($contents, $offset, (int) $match[2]);
				$offset += (int) $match[2];
				if ($match[1] === 'meta') {
					$meta = unserialize($frame);
				}
			}
		}

		self::assertIsArray($meta);

		return $meta;
	}

	/**
	 * @return array{findings: list<string>, diagnostics: string}
	 */
	private function spawn(
		string $projectRoot,
		string $srcDir,
		string $tmpDir,
		string $storeDir,
		bool $storeEnabled = true
	): array
	{
		$isolated = LattePhpstanConfig::create(
			self::REAL_CONFIG_PATH,
			[$srcDir],
			$tmpDir,
			[
				'orisai.nette.latte.discovery.enabled' => $storeEnabled,
				'orisai.nette.latte.discovery.storePath' => $storeDir,
			],
		);

		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				// -vv is what makes the raw formatter append the [identifier=...] half of each line and
				// the result-cache diagnostics this file's second row reads.
				'-vv',
				'-c',
				$isolated->getConfigPath(),
			],
			$projectRoot,
		);
		$process->run();

		return [
			'findings' => $this->findings($process->getOutput(), $projectRoot),
			'diagnostics' => $process->getOutput() . $process->getErrorOutput(),
		];
	}

	/**
	 * The findings of a run as file, line, message and identifier.
	 *
	 * @return list<string>
	 */
	private function findings(string $raw, string $projectRoot): array
	{
		// Keep the line and message: every finding of this corpus reports variable.undefined on one template file, so
		// file and identifier alone are identical whether the link was read or not.
		$findings = [];
		foreach (explode("\n", str_replace($projectRoot . '/', '', $raw)) as $line) {
			if (preg_match('~^(.+?:\d+):(.*) \[identifier=([^\]]+)\]$~', $line, $matches) !== 1) {
				continue;
			}

			$findings[] = $matches[1] . ' :: ' . $matches[2] . ' :: ' . $matches[3];
		}

		sort($findings);

		return $findings;
	}

}
