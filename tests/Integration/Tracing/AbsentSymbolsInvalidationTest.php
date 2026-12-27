<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function array_filter;
use function array_values;
use function basename;
use function dirname;
use function explode;
use function glob;
use function preg_match;
use function str_replace;
use function strpos;
use function strrpos;
use function substr;
use function ucfirst;

/**
 * What analysed code names and does not exist appears, changes and goes away: a warm run finds what a run without any
 * cache does. A second control reads each symbol the same way, as PHPStan resolves a declaration once per process.
 */
final class AbsentSymbolsInvalidationTest extends BaseTestCase
{

	private const Fixture = __DIR__ . '/../../Fixtures/AbsentSymbols';

	/** Readers whose findings are in the file that appears. */
	private const ShownIn = [
		'TemplateFileReader' => 'absent-view.latte',
		'TemplateLayoutReader' => 'absent-layout.latte',
		'TemplateIncludeReader' => 'absent-include.latte',
	];

	private string $only = '';

	/** @var list<InvalidationScenario> */
	private array $scenarios = [];

	protected function tearDown(): void
	{
		foreach ($this->scenarios as $scenario) {
			$scenario->cleanup();
		}

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function readers(): iterable
	{
		yield 'every reader' => [''];

		// The form's class is resolved before PHPStan analyses a file, and no other reader is analysed again for its own.
		yield 'the parent of a class alone' => ['FormParentReader|HeirForm|AbsentParentForm'];
	}

	/**
	 * @dataProvider readers
	 */
	public function testWhatAppearsChangesAndGoesAwayGivesTheFindingsOfAFirstRun(string $only): void
	{
		$this->only = $only;
		$warm = $this->scenario();
		$cold = $this->scenario();
		$absent = self::findings($warm);
		$previous = $absent;
		foreach (['made', 'changed'] as $made) {
			foreach ($this->filesOf('absent') as $path) {
				$contents = str_replace(['made', 'Made'], [$made, ucfirst($made)], FileSystem::read($path));
				$warm->write(basename($path), $contents);
				$cold->write(basename($path), $contents);
			}

			FileSystem::delete($cold->getTmpDir());
			$expected = self::findings($cold);
			$this->assertEveryReaderShows($previous, $expected);
			self::assertSame($expected, self::findings($warm), $made);
			$previous = $expected;
		}

		foreach ($this->filesOf('absent') as $path) {
			$warm->delete(basename($path));
		}

		self::assertSame($absent, self::findings($warm));
	}

	private static function findings(InvalidationScenario $scenario): string
	{
		return str_replace($scenario->projectRelative(''), '', $scenario->settle()->getErrorText());
	}

	private function assertEveryReaderShows(string $previous, string $expected): void
	{
		foreach ($this->filesOf('reading') as $path) {
			$reader = basename($path, '.php');
			if (substr($reader, -6) !== 'Reader') {
				continue;
			}

			$shown = self::ShownIn[$reader] ?? $reader . '.';
			self::assertNotSame(self::linesOf($previous, $shown), self::linesOf($expected, $shown), $reader);
		}
	}

	/**
	 * @return list<string>
	 */
	private static function linesOf(string $findings, string $file): array
	{
		return array_values(array_filter(
			explode("\n", $findings),
			static fn (string $line): bool => strpos($line, $file) === 0,
		));
	}

	private function scenario(): InvalidationScenario
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 3),
			'absent-symbols',
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				dirname(__DIR__) . '/LatteForms/Fixtures/integration.neon',
				$paths,
				$tmpDir,
				['orisai.nette.latte.discovery.storePath' => $paths[0] . '/discovery'],
			)->getConfigPath(),
		);
		$this->scenarios[] = $scenario;
		$templates = [];
		foreach ($this->filesOf('reading') as $path) {
			$name = basename($path);
			$contents = FileSystem::read($path);
			$scenario->write($name, $contents);
			$reader = substr($name, 0, (int) strrpos($name, '.'));
			if (substr($reader, -6) !== 'Reader') {
				continue;
			}

			$second = str_replace($reader, 'Second' . $reader, $name);
			$scenario->write($second, str_replace($reader, 'Second' . $reader, $contents));
			foreach ([$name, $second] as $file) {
				if ((new SplFileInfo($file))->getExtension() === 'latte') {
					$templates[] = $scenario->projectRelative($file);
				}
			}
		}

		DiscoveryStore::bootstrap($scenario->getSourceDir() . '/discovery', $templates);

		return $scenario;
	}

	/**
	 * @return list<string>
	 */
	private function filesOf(string $directory): array
	{
		$files = glob(self::Fixture . '/' . $directory . '/*');
		self::assertNotFalse($files);

		return array_values(array_filter(
			$files,
			fn (string $file): bool => preg_match("~/({$this->only})[^/]*$~", $file) === 1,
		));
	}

}
