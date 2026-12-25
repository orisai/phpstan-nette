<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function getenv;
use function glob;
use function implode;
use function preg_match_all;
use function preg_quote;
use function sort;
use function str_replace;
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * A form PHP code hands to a template is judged there by the fields the code gave it, whatever way it takes.
 */
final class HandedFormsSpawnTest extends BaseTestCase
{

	private const FIXTURES = 'tests/Integration/LatteForms/Fixtures/';

	private const PREFIX = 'Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\\';

	/**
	 * @testWith ["HandedForms", "*.latte"]
	 *           ["HandedPresenterForms", "templates/*.latte"]
	 */
	public function testTheFieldsOfAHandedFormAreKnownInTheTemplate(string $directory, string $templates): void
	{
		$expectedFile = __DIR__ . '/Fixtures/' . $directory . '/expected.txt';
		$actual = implode("\n", self::analyse($directory, $templates)) . "\n";

		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write($expectedFile, $actual);
		}

		self::assertSame(FileSystem::read($expectedFile), $actual);
	}

	/**
	 * @return list<string>
	 */
	private static function analyse(string $directory, string $pattern): array
	{
		$root = dirname(__DIR__, 3);
		$templates = [];
		$found = glob($root . '/' . self::FIXTURES . $directory . '/' . $pattern);
		foreach ($found === false ? [] : $found as $template) {
			$templates[] = str_replace($root . '/', '', $template);
		}

		$tmpDir = TempDirectory::path('handed-forms');
		$store = $tmpDir . '/discovery';
		DiscoveryStore::bootstrap($store, $templates);
		try {
			$isolated = LattePhpstanConfig::create(
				__DIR__ . '/Fixtures/form-renderer.neon',
				[$root . '/' . self::FIXTURES . $directory],
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $store,
					'orisai.nette.latte.templateFactoryContainerLoader' =>
						__DIR__ . '/Fixtures/handed-presenters-container-loader.php',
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

		$prefix = preg_quote($root . '/' . self::FIXTURES . $directory . '/', '~');
		preg_match_all(
			'~^' . $prefix . '(?<file>[^:]+\.latte):(?<line>\d+):(?<message>.*)$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$findings = [];
		foreach ($matches as $match) {
			$findings[] = $match['file'] . ':' . $match['line'] . ' ' . str_replace(
				self::PREFIX . $directory . '\\',
				'~',
				$match['message'],
			);
		}

		sort($findings);

		return $findings === [] ? [$out] : $findings;
	}

}
