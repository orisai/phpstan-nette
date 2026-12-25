<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing;

use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\AnalysedFileLog;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_map;
use function array_values;
use function count;
use function dirname;
use function glob;
use function implode;
use function is_array;
use function preg_match;
use function sort;
use function str_replace;
use const PHP_BINARY;

/**
 * Every finding, dumped type and typed read of a large set of fixtures is the same whichever worker analyses a file and
 * whatever it analysed before, also where PHPStan's AST cache keeps a single file.
 */
final class WorkerAndOrderParitySpawnTest extends BaseTestCase
{

	private const PATHS = [
		'tests/Doubles/Component',
		'tests/Integration/LatteForms/Fixtures',
		'tests/Unit/Forms/Inference/Fixtures',
		'tests/Unit/Latte/Fixtures/Rule',
		'tests/Unit/Link/Fixtures',
	];

	private const RENDERED = 'tests/Integration/LatteForms/Fixtures/HandedForms/*.latte';

	public function testTheFindingsAreTheSameWhateverTheWorkersAndTheOrder(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('One dependency profile is enough: the runs are compared with each other.');
		}

		[$expected, $sorted] = self::analyse(null, 256, 5);
		self::assertCount(1, $sorted);
		self::assertGreaterThan(3_000, count($expected));
		self::assertStringContainsString('orisai.nette.latte.renderPossibleTypeMismatch', implode("\n", $expected));

		$firsts = [self::firsts($sorted)];
		foreach ([2 => 3, 4 => 5] as $workers => $jobSize) {
			[$findings, $orders] = self::analyse($workers, 1, $jobSize);
			self::assertGreaterThan(1, count($orders));
			self::assertSame(
				['missing' => [], 'added' => []],
				[
					'missing' => array_values(array_diff($expected, $findings)),
					'added' => array_values(array_diff($findings, $expected)),
				],
				$workers . ' workers',
			);
			self::assertCount(count($expected), $findings);
			self::assertNotContains(self::firsts($orders), $firsts, 'the runs start with other files');
			$firsts[] = self::firsts($orders);
		}
	}

	/**
	 * @param array<int, list<string>> $orders
	 */
	private static function firsts(array $orders): string
	{
		$firsts = array_map(static fn (array $order): string => $order[0], $orders);
		sort($firsts);

		return implode("\n", $firsts);
	}

	/**
	 * @param int|null $workers null analyses in the main process, in the order of the paths
	 * @return array{list<string>, array<int, list<string>>} the findings, and the files of each process in their order
	 */
	private static function analyse(?int $workers, int $cachedTrees, int $jobSize): array
	{
		$root = dirname(__DIR__, 3);
		$paths = array_map(static fn (string $path): string => $root . '/' . $path, self::PATHS);
		$tmpDir = TempDirectory::path('worker-order-parity');
		$templates = glob($root . '/' . self::RENDERED);
		DiscoveryStore::bootstrap(
			$tmpDir . '/discovery',
			array_map(
				static fn (string $template): string => str_replace($root . '/', '', $template),
				$templates === false ? [] : $templates,
			),
		);
		$isolated = IsolatedPhpstanConfig::create(
			$root . '/tests/Integration/Component/Tree/Narrowing/narrowing.neon',
			$paths,
			$tmpDir,
			[
				'fileExtensions' => ['php', 'latte'],
				'cache.nodesByStringCountMax' => $cachedTrees,
				'orisai.nette.latte.enabled' => true,
				'orisai.nette.latte.discovery.enabled' => true,
				'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
				'parallel.jobSize' => $jobSize,
				'parallel.loadLimit' => null,
				'parallel.maximumNumberOfProcesses' => $workers ?? 1,
			],
		);
		try {
			$log = new AnalysedFileLog($isolated->getConfigPath(), $isolated->getTmpDir());
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'-c',
					$log->getConfigPath(),
					'--error-format=json',
					'--no-progress',
					'--memory-limit=4G',
					...($workers === null ? ['--debug'] : []),
				],
				$root,
				$log->env(),
			);
			$process->setTimeout(600.0);
			$process->run();

			return [
				self::findings($process->getOutput(), $root, $process->getErrorOutput()),
				$log->orders($root),
			];
		} finally {
			$isolated->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $output, string $root, string $errors): array
	{
		self::assertSame(1, preg_match('~^\{"totals".*\}$~m', $output, $match), $output . $errors);
		$decoded = Json::decode($match[0], Json::FORCE_ARRAY);
		self::assertIsArray($decoded);
		self::assertSame([], $decoded['errors']);
		self::assertIsArray($decoded['files']);

		$findings = [];
		foreach ($decoded['files'] as $file => $result) {
			self::assertTrue(is_array($result) && is_array($result['messages']));
			foreach ($result['messages'] as $message) {
				self::assertIsArray($message);
				$findings[] = str_replace($root . '/', '', implode(' :: ', [
					$file . ':' . $message['line'],
					$message['identifier'] ?? '',
					$message['message'],
					$message['tip'] ?? '',
				]));
			}
		}

		sort($findings);

		return $findings;
	}

}
