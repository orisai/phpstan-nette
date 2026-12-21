<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Rule;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function strlen;
use function substr;
use const PHP_BINARY;

/**
 * The site scope capture against real narrowed types, in a spawn from the repository root.
 *
 * @group latte2
 */
final class LatteSiteScopeCaptureIntegrationTest extends BaseTestCase
{

	private const FixtureDir = __DIR__ . '/../../../Unit/Latte/Fixtures/Rule/SiteScopeCapture';

	public function testCapturesNarrowedAmbientVarAndCompoundArgExpressionEndToEnd(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratchDir = TempDirectory::path('latte-sitescope-capture');
		FileSystem::createDir($scratchDir);

		try {
			$storeDir = $scratchDir . '/store';
			// The bootstrap gate (LatteSiteScopeWriterRule) only writes when the store directory
			// already exists - pre-seed it so this spawn can observe a real write.
			SiteScopeStore::bootstrap($storeDir, []);

			$configPath = $this->writeWrapperConfig($scratchDir, $storeDir);

			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=8',
					'--error-format=raw',
					'-c',
					$configPath,
				],
				$projectRoot,
			);
			$process->setTimeout(120.0);
			$process->run();

			$store = new SiteScopeStore($storeDir);
			$raw = $this->allEntries($store);
			self::assertNotSame(
				[],
				$raw,
				'spawn must produce a valid store slice: ' . $process->getOutput() . $process->getErrorOutput(),
			);

			$narrowedEntry = $this->findEntry($store, $raw, '#narrowed-target.latte');
			self::assertNotNull($narrowedEntry, 'file-form anchor must be captured: ' . $process->getOutput());
			self::assertSame(
				'stdClass',
				$narrowedEntry['vars']['x'] ?? null,
				'the {if $x !== null} guard must narrow the manifest-captured var from stdClass|null to stdClass',
			);

			$wrapEntry = $this->findEntry($store, $raw, '#wrap');
			self::assertNotNull($wrapEntry, 'untyped-param block anchor must be captured');
			self::assertSame(
				'non-falsy-string',
				$wrapEntry['args']['inner'] ?? null,
				'the compound arg expression $y . \'!\' must be captured by its own real type',
			);
		} finally {
			FileSystem::delete($scratchDir);
		}
	}

	private function writeWrapperConfig(string $scratchDir, string $storeDir): string
	{
		$configPath = $scratchDir . '/wrapper.neon';
		FileSystem::write(
			$configPath,
			Neon::encode(
				[
					'includes' => [__DIR__ . '/../Integration/Fixtures/integration.neon'],
					'parameters' => [
						'tmpDir' => $scratchDir,
						'fileExtensions' => ['php', 'latte'],
						'orisai' => ['nette' => [
							'latte' => [
								'enabled' => true,
								'narrowing' => ['storePath' => $storeDir],
							],
						]],
						'paths!' => [self::FixtureDir],
					],
				],
				true,
			),
		);

		return $configPath;
	}

	/**
	 * All entries of the store, through its private entries() accessor, which triggers the lazy directory load.
	 *
	 * @return array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>
	 */
	private function allEntries(SiteScopeStore $store): array
	{
		$method = new ReflectionMethod(SiteScopeStore::class, 'entries');
		$method->setAccessible(true);

		/** @var array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $entries */
		$entries = $method->invoke($store);

		return $entries;
	}

	/**
	 * @param array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}> $raw
	 * @return array{sha: string, vars: array<string, string>, args: array<string, string>}|null
	 */
	private function findEntry(SiteScopeStore $store, array $raw, string $rawTargetFragment): ?array
	{
		foreach ($raw as $key => $entry) {
			if (substr($key, -strlen($rawTargetFragment)) !== $rawTargetFragment) {
				continue;
			}

			$found = $store->get($key, $entry['sha']);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}

}
