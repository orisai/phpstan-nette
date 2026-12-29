<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUsesStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryStoreLinkedControl;
use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_keys;
use function array_values;
use function dirname;
use function function_exists;
use function is_array;
use function ksort;
use function preg_quote;
use function preg_replace;
use function preg_replace_callback;
use function realpath;
use function serialize;
use function sha1;
use function strlen;
use function strpos;
use function substr;
use function time;
use function touch;
use function unserialize;
use const PHP_BINARY;

/**
 * The pre-analysis build in forked workers stores what the one-process build stores, byte for byte, whatever the worker
 * count and whichever worker dies, extension-declared values aside.
 */
final class PreAnalysisParallelBuildTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/discovery-build-parallel.neon';

	private const PHPSTAN_STUBS = '/jetbrains/phpstorm-stubs/';

	private static ?string $tmpDir = null;

	protected function setUp(): void
	{
		parent::setUp();
		if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
			self::markTestSkipped('Forking needs the pcntl and posix extensions.');
		}
	}

	protected function tearDown(): void
	{
		FileSystem::delete(self::tmpDir());
		parent::tearDown();
	}

	public function testTheLatteFixturesStoreTheSameInWorkersAsInOneProcess(): void
	{
		$path = self::fixtures();
		[$serial, $serialCounts] = $this->build(self::CONFIG, $path, 1);
		self::assertSame(0, $serialCounts['forks']);
		self::assertGreaterThan(0, $serialCounts['bodiesEntered']);
		self::assertGreaterThan(0, $serialCounts['extracted']);
		self::assertGreaterThan(0, $serialCounts['fileUses']);

		foreach ([2, 5] as $workers) {
			[$parallel, $counts] = $this->build(self::CONFIG, $path, $workers);
			self::assertSame($workers * 2, $counts['forks'], 'the read-ahead and the walks each fork every worker');
			self::assertSame(0, $counts['failures']);
			self::assertSame(0, $counts['bodiesEntered'], 'the main process walks nothing the workers walked');
			self::assertSame(0, $counts['extracted'], 'the main process reads what the workers extracted of the files');
			self::assertSame(0, $counts['fileUses'], 'the main process reads the uses the workers stored');
			self::assertSame($serialCounts['linked'], $counts['linked']);
			self::assertSameStores($serial, $parallel);
		}
	}

	public function testAGeneratedApplicationStoresTheSameInWorkersAsInOneProcess(): void
	{
		$app = TempDirectory::inProject('parallel-build-app');
		try {
			$config = $this->generateApplication($app);

			[$serial, $serialCounts] = $this->build($config, $app . '/app', 1);
			[$parallel, $counts] = $this->build($config, $app . '/app', 4);

			self::assertSame(8, $counts['forks']);
			self::assertSame(0, $counts['failures']);
			self::assertGreaterThan(50, $serialCounts['linked']);
			self::assertGreaterThan(0, $serialCounts['dicUsages']);
			self::assertSame(
				$serialCounts['dicUsages'],
				$counts['dicUsages'],
				'the main process parses the containers before the walks fork',
			);
			self::assertSame($serialCounts['linked'], $counts['linked']);
			self::assertSameStores($serial, $parallel);
		} finally {
			FileSystem::delete($app);
		}
	}

	public function testTypedTemplatesOfManyRenderersAreJudgedTheSameInWorkersAsInOneProcess(): void
	{
		$app = TempDirectory::inProject('parallel-build-typed');
		try {
			$config = self::typedTemplates($app, 200);

			[, $serialCounts] = $this->build($config, $app . '/app', 1);
			[, $counts] = $this->build($config, $app . '/app', 2);

			self::assertSame(6, $counts['forks'], 'the read-ahead, the walks and the judged renderers each fork');
			self::assertSame(0, $counts['failures']);
			$judged = $counts['judged'];
			self::assertCount(200, $judged['classes']);
			self::assertSame(['title' => 'reported'], $judged['classes']['Item1Template']);
			self::assertSame(['title' => 'initialised'], $judged['classes']['Item2Template']);
			self::assertCount(100, $judged['findings']);
			self::assertSame($serialCounts['judged'], $judged);
		} finally {
			FileSystem::delete($app);
		}
	}

	public function testTheWorkersSettleWhatMethodsAddToFormsOfOtherObjects(): void
	{
		$app = TempDirectory::inProject('parallel-build-outside');
		try {
			$config = self::typedTemplates($app, 40);
			FileSystem::write($app . '/app/HostPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */
abstract class ListControl extends Nette\Application\UI\Control
{

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		return new Nette\Application\UI\Form();
	}

}

final class OwnControl extends Nette\Application\UI\Control
{

	public function __construct()
	{
		$this['form']->addText('own');
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		return new Nette\Application\UI\Form();
	}

}

final class HostPresenter extends Nette\Application\UI\Presenter
{

	public function actionEdit(): void
	{
		$items = $this['list']['form']->getValues('array');
		$this['list']['form']->addSelect('edited', null, $items);
	}

	public function actionCopy(): void
	{
		$this['list']['form']->addText('copied');
		$this['list']['form']['rows']->addText('nested');
		$found = [];
		$found['plain']['id'] = $this->getParameter('id');
	}

	protected function createComponentList(): ListControl
	{
		return $this->context->getByType(ListControl::class);
	}

}

PHP);

			[, $serialCounts] = $this->build($config, $app . '/app', 1);
			[, $counts] = $this->build($config, $app . '/app', 2);

			self::assertSame(3, $serialCounts['aheadQuestions'], 'no class has a factory of the other two names');
			self::assertSame(3, $counts['aheadQuestions']);
			self::assertSame(4, $counts['forks']);
			self::assertSame(3, $serialCounts['aheadLeft'], 'no unit of this application asks for them');
			self::assertSame(0, $counts['aheadLeft']);
			self::assertSame([1, 2], $counts['factoryForms'], 'of the abstract class, and of the others');
			self::assertGreaterThan(0, $serialCounts['factoryFormsLeft']);
			self::assertSame(0, $counts['factoryFormsLeft']);
		} finally {
			FileSystem::delete($app);
		}
	}

	public function testTheUnitsOfAWorkerThatDiesAreComputedInTheMainProcess(): void
	{
		$path = self::fixtures();
		[$serial] = $this->build(self::CONFIG, $path, 1);
		[$parallel, $counts] = $this->build(self::CONFIG, $path, 3, 'kill');

		self::assertSame(
			4,
			$counts['failures'],
			'the worker computing the renderer dies in both rounds of the read-ahead and of the walks',
		);
		self::assertGreaterThan(0, $counts['redone']);
		self::assertSameStores($serial, $parallel);
	}

	public function testABuildOverKeptStoresForksNothingAndWalksNothing(): void
	{
		$path = self::fixtures();
		[$first, $firstCounts] = $this->build(self::CONFIG, $path, 4);
		[$second, $secondCounts] = $this->build(self::CONFIG, $path, 4, 'none', true);

		self::assertSame(8, $firstCounts['forks']);
		self::assertSame(0, $secondCounts['forks']);
		self::assertSame(0, $secondCounts['bodiesEntered']);
		self::assertSame($first, $second);
	}

	/**
	 * The workers store the uses of files the builds may ask for, one process those they asked for.
	 *
	 * @param array<string, array{string, list<string>}> $serial
	 * @param array<string, array{string, list<string>}> $parallel
	 */
	private static function assertSameStores(array $serial, array $parallel): void
	{
		$ahead = array_filter(
			array_diff_key($parallel, $serial),
			static fn (array $entry): bool => $entry[1] === [FileUsesStore::VARIABLE_KEY],
		);
		self::assertSame(array_keys($serial), array_keys(array_diff_key($parallel, $ahead)));
		foreach ($serial as $file => [$content, $values]) {
			self::assertSame($content, $parallel[$file][0], $file);
			self::assertSame([], array_values(array_diff($values, $parallel[$file][1])), $file);
		}
	}

	/**
	 * @return array{array<string, array{string, list<string>}>, array{linked: int, forks: int, redone: int, failures: int, bodiesEntered: int, extracted: int, fileUses: int, dicUsages: int, aheadQuestions: int, aheadLeft: int, factoryForms: array{int, int}, factoryFormsLeft: int, judged: array{classes: array<string, array<string, string>>, findings: array<string, list<mixed>>}}}
	 */
	private function build(
		string $config,
		string $path,
		int $workers,
		string $fault = 'none',
		bool $kept = false
	): array
	{
		// Every build of a test in one directory: the configuration's salt, which keys the entries, holds paths under it.
		$tmpDir = self::tmpDir();
		if (!$kept) {
			FileSystem::delete($tmpDir);
		}

		$isolated = IsolatedPhpstanConfig::create($config, [], $tmpDir);
		$process = new Process(
			[
				PHP_BINARY,
				__DIR__ . '/discovery-build.php',
				$isolated->getConfigPath(),
				$tmpDir,
				$path,
				$fault,
				DiscoveryStoreLinkedControl::class,
				(string) $workers,
			],
		);
		$process->setTimeout(600.0);
		$process->run();
		self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
		$result = Json::decode($process->getOutput(), Json::FORCE_ARRAY);
		self::assertIsArray($result);

		/** @var array{linked: int, forks: int, redone: int, failures: int, bodiesEntered: int, extracted: int, fileUses: int, dicUsages: int, aheadQuestions: int, aheadLeft: int, factoryForms: array{int, int}, factoryFormsLeft: int, judged: array{classes: array<string, array<string, string>>, findings: array<string, list<mixed>>}} $counts */
		$counts = [
			'linked' => $result['linked'],
			'forks' => $result['forks'],
			'redone' => $result['redone'],
			'failures' => $result['failures'],
			'bodiesEntered' => $result['bodiesEntered'],
			'extracted' => $result['extracted'],
			'fileUses' => $result['fileUses'],
			'dicUsages' => $result['dicUsages'],
			'aheadQuestions' => $result['aheadQuestions'],
			'aheadLeft' => $result['aheadLeft'],
			'factoryForms' => $result['factoryForms'],
			'factoryFormsLeft' => $result['factoryFormsLeft'],
			'judged' => $result['judged'],
		];

		return [self::stores($tmpDir), $counts];
	}

	/**
	 * @return array<string, array{string, list<string>}>
	 */
	private static function stores(string $tmpDir): array
	{
		$stores = [];
		foreach (Finder::findFiles('*')->from($tmpDir) as $file => $info) {
			$relative = substr($file, strlen($tmpDir) + 1);
			// The container, PHPStan's listing of the directories it scanned in the order the process asked, and the facts per
			// content of the files the main process asked for.
			if (
				strpos($relative, 'cache/nette.configurator/') === 0
				|| $relative === 'cache/directory-listings.bin'
				|| strpos($relative, '/token-facts-') !== false
				|| $relative === 'wrapper.neon'
			) {
				continue;
			}

			$content = FileSystem::read($file);
			$values = strpos($content, FileUsesStore::VARIABLE_KEY) === false ? [] : [FileUsesStore::VARIABLE_KEY];
			$entry = strpos($relative, 'latte-analysis-cache/') === 0 ? @unserialize($content) : false;
			if (is_array($entry)) {
				foreach (['valueDependencies', 'values'] as $key) {
					if (!isset($entry[$key]) || !is_array($entry[$key])) {
						continue;
					}

					foreach ($entry[$key] as $value) {
						$value = serialize($value);
						if (strpos($value, self::PHPSTAN_STUBS) === false) {
							$values[] = $value;
						}
					}

					unset($entry[$key]);
				}

				$content = serialize($entry);
			}

			// PHPStan's own source locator cache keeps the stat of a file or not, depending on what the process read before.
			$content = (string) preg_replace('~i:1;s:\d+:"\d+:\d+:\d+:\d+:\d+";~', 'i:1;N;', $content);

			// A stub PHPStan bundles is recorded by what reflects a built-in class first in the process; the version of
			// PHPStan is part of every key.
			$stubs = 's:\d+:"[^"]*' . preg_quote(self::PHPSTAN_STUBS, '~') . '[^"]*";s:40:"[0-9a-f]{40}";';
			$content = (string) preg_replace_callback(
				'~a:\d+:\{((?:s:\d+:"[^"]*";s:\d+:"[^"]*";)+)\}~',
				static fn (array $m): string => '{' . preg_replace('~' . $stubs . '~', '', $m[1]) . '}',
				$content,
			);

			// A stub file is named by a path with `..` segments where reflection's stubber located it itself.
			$content = (string) preg_replace('~s:\d+:"~', 's:"', $content);
			do {
				$content = (string) preg_replace('~/(?!\.\./)[^/"]+/\.\./~', '/', $content, -1, $replaced);
			} while ($replaced > 0);

			$stores[$relative] = [sha1($content), $values];
		}

		ksort($stores);

		return $stores;
	}

	private static function tmpDir(): string
	{
		return self::$tmpDir ??= TempDirectory::path('parallel-build');
	}

	private static function fixtures(): string
	{
		$path = realpath(__DIR__ . '/../Fixtures');
		self::assertNotFalse($path);

		return $path;
	}

	/** Controls each rendering a typed template of its own, every other one with its property assigned. */
	private static function typedTemplates(string $app, int $controls): string
	{
		for ($i = 1; $i <= $controls; $i++) {
			$assign = $i % 2 === 0 ? "\$this->template->title = 'title';" : '';
			FileSystem::write($app . '/app/Item' . $i . 'Control.php', <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read Item{$i}Template \$template
 */
final class Item{$i}Control extends Nette\Application\UI\Control
{

	public function render(): void
	{
		{$assign}
		\$this->template->render(__DIR__ . '/item.latte');
	}

}

PHP);
			FileSystem::write($app . '/app/Item' . $i . 'Template.php', <<<PHP
<?php declare(strict_types = 1);

final class Item{$i}Template extends Nette\Bridges\ApplicationLatte\Template
{

	public string \$title;

}

PHP);
		}

		FileSystem::write($app . '/app/item.latte', '{$title}');
		foreach (Finder::findFiles('*')->from($app) as $file => $info) {
			touch($file, time() - 3600);
		}

		$config = $app . '/discovery-build.neon';
		FileSystem::write($config, Neon::encode([
			'includes' => [dirname(__DIR__, 5) . '/tests/extension.neon'],
			'parameters' => [
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'paths' => [$app . '/app'],
				'checkUninitializedProperties' => true,
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
		], true));

		return $config;
	}

	private function generateApplication(string $app): string
	{
		$root = dirname(__DIR__, 5);
		$process = new Process(
			[PHP_BINARY, $root . '/tools/profiling/generate.php', $app, $root, '24', '40', '6', '12', '100'],
		);
		$process->setTimeout(600.0);
		$process->run();
		self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

		// PHPStan keeps no stat of a file changed in the last seconds, so the builds see files of one age.
		foreach (Finder::findFiles('*')->from($app) as $file => $info) {
			touch($file, time() - 3600);
		}

		$config = $app . '/discovery-build.neon';
		FileSystem::write($config, Neon::encode([
			'includes' => [$root . '/tests/extension.neon'],
			'parameters' => [
				'phpVersion' => 80400,
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'paths' => [$app . '/app', $app . '/scripts'],
				'scanDirectories' => [$app . '/lib'],
				'reportUnmatchedIgnoredErrors' => false,
				'orisai' => [
					'nette' => [
						'dic' => ['containerLoader' => $app . '/container-loader.php'],
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'formulas' => ['Gen\Control\BaseControl' => 'dirname-templates-lcfirst'],
							],
							'templateFactoryContainerLoader' => $app . '/container-loader.php',
						],
					],
				],
			],
		], true));

		return $config;
	}

}
