<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Latte\Extension;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function class_exists;
use function dirname;
use function getenv;
use function getmypid;
use function glob;
use function implode;
use function preg_match_all;
use function preg_quote;
use function sort;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use const PHP_BINARY;
use const PREG_SET_ORDER;

final class TemplateRowsSpawnTest extends BaseTestCase
{

	private const FIXTURES = 'tests/Integration/LatteForms/Fixtures/TemplateRows';

	private const PREFIX = 'Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateRows\\';

	public function testTheMacrosInsideReplicatorRowsAreChecked(): void
	{
		$expectedFile = __DIR__ . '/Fixtures/TemplateRows/expected/'
			. (class_exists(Extension::class) ? 'latte3' : 'latte2') . '.txt';
		$actual = implode("\n", self::analyse()) . "\n";

		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write($expectedFile, $actual);
		}

		self::assertSame(FileSystem::read($expectedFile), $actual);
	}

	/**
	 * @return list<string>
	 */
	private static function analyse(): array
	{
		$root = dirname(__DIR__, 3);
		$templates = [];
		$found = glob($root . '/' . self::FIXTURES . '/*.latte');
		foreach ($found === false ? [] : $found as $template) {
			$templates[] = str_replace($root . '/', '', $template);
		}

		$tmpDir = sys_get_temp_dir() . '/template-rows-' . getmypid() . '-' . uniqid('', true);
		$store = $tmpDir . '/discovery';
		DiscoveryStore::bootstrap($store, $templates);
		try {
			$isolated = LattePhpstanConfig::create(
				__DIR__ . '/Fixtures/factory-service.neon',
				[$root . '/' . self::FIXTURES],
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $store,
					'orisai.nette.latte.firstPartyPaths' => [$root . '/' . self::FIXTURES],
				],
			);
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--error-format=raw',
					'-c',
					$isolated->getConfigPath(),
				],
				$root,
			);
			$process->setTimeout(600.0);
			$process->run();
			$out = $process->getOutput() . $process->getErrorOutput();
		} finally {
			FileSystem::delete($tmpDir);
		}

		$prefix = preg_quote($root . '/' . self::FIXTURES . '/', '~');
		preg_match_all(
			'~^' . $prefix . '(?<file>[^/]+):(?<line>\d+):(?<message>.*)$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$findings = [];
		foreach ($matches as $match) {
			$findings[] = $match['file'] . ':' . $match['line'] . ' ' . str_replace(
				self::PREFIX,
				'~',
				$match['message'],
			);
		}

		sort($findings);

		return $findings === [] ? [$out] : $findings;
	}

}
