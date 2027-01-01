<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing;

use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SplitRuns;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function dirname;
use function implode;
use function preg_match;
use function sort;
use function strlen;
use function substr;

/**
 * Every finding, dumped type and typed read of the fixtures is the same whichever worker analyses a file, whatever it
 * analysed before and whatever an earlier run stored, also where PHPStan's AST cache keeps a single file.
 */
final class WorkerAndOrderParitySpawnTest extends BaseTestCase
{

	/**
	 * With a syntax error of an older PHP PHPStan reports nothing else; PHP does not compile the owner, and another
	 * extension of the configuration loads it.
	 */
	private const LEFT_OUT = '~/Php85/|/Component/Tree/Fixtures/TreeMadeOwner\.php$|Test(?:Case)?\.php$~';

	public function testTheFindingsAreTheSameWhateverTheWorkersAndTheOrder(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('One dependency profile is enough: the runs are compared with each other.');
		}

		$runs = self::runs();
		$expected = $runs->inOneProcess();
		$firsts = [self::firsts($runs->orders())];
		self::assertCount(1, $runs->orders());
		self::assertGreaterThan(12_000, count($expected));
		self::assertStringContainsString('orisai.nette.latte.renderPossibleTypeMismatch', implode("\n", $expected));

		$stored = $runs->dealt(5, 1);
		$firsts[] = self::firsts($runs->orders());
		self::assertSameFindings($expected, $stored, 'five workers over the stores of the first run');

		$runs = self::runs();
		$cold = $runs->dealt(4, 2);
		$firsts[] = self::firsts($runs->orders());
		self::assertSameFindings($expected, $cold, 'four workers over no stores');

		self::assertSame([0, 1, 2], array_keys(array_unique($firsts)), 'the runs start with other files');
	}

	private static function runs(): SplitRuns
	{
		$root = dirname(__DIR__, 3);
		$tmpDir = TempDirectory::path('worker-order-parity');

		return new SplitRuns(
			$root . '/tests/Integration/Component/Tree/Narrowing/narrowing.neon',
			self::fixtures($root),
			$tmpDir,
			[
				'fileExtensions' => ['php', 'latte'],
				'orisai.nette.latte.enabled' => true,
				'orisai.nette.latte.discovery.enabled' => true,
				'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
			],
		);
	}

	/**
	 * @return list<string>
	 */
	private static function fixtures(string $root): array
	{
		$files = [];
		foreach (Finder::findFiles('*.php', '*.latte')->from($root . '/tests') as $file) {
			$path = substr((string) $file, strlen($root) + 1);
			if (
				preg_match('~/Fixtures/|^tests/(?:Fixtures|Doubles/Component)/~', $path) === 1
				&& preg_match(self::LEFT_OUT, $path) !== 1
			) {
				$files[] = (string) $file;
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * @param list<string> $expected
	 * @param list<string> $findings
	 */
	private static function assertSameFindings(array $expected, array $findings, string $run): void
	{
		self::assertSame(
			['missing' => [], 'added' => []],
			[
				'missing' => array_values(array_diff($expected, $findings)),
				'added' => array_values(array_diff($findings, $expected)),
			],
			$run,
		);
		self::assertCount(count($expected), $findings, $run);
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

}
