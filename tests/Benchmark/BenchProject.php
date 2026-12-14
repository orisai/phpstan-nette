<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;
use PHPStan\DependencyInjection\Container;
use PHPStan\DependencyInjection\ContainerFactory;
use PHPStan\ExtensionInstaller\GeneratedConfig;
use PHPStan\File\FileFinder;
use PHPStan\Parser\PathRoutingParser;
use Tally\ScratchDirectory;
use function array_values;
use function assert;
use function basename;
use function is_dir;
use function realpath;

/**
 * A PHPStan container over one of the configs in tools/tally/analysis, compiled into the case's scratch directory.
 * A boot removes what the extension and PHPStan persisted there except the compiled container, unless asked to keep
 * it, so the counted run starts as cold as the native run Tally starts before it.
 */
final class BenchProject
{

	public const ROOT = __DIR__ . '/../..';

	private const CONFIG_DIR = self::ROOT . '/tools/tally/analysis';

	private Container $container;

	/** @var list<string> */
	private array $files;

	/**
	 * @param list<string> $files
	 */
	private function __construct(Container $container, array $files)
	{
		$this->container = $container;
		$this->files = $files;
	}

	public static function boot(ScratchDirectory $scratch, string $config, bool $keepCaches = false): self
	{
		$configFile = self::CONFIG_DIR . '/' . $config . '.neon';
		/** @var array{parameters: array{paths: list<string>}} $decoded */
		$decoded = Neon::decodeFile($configFile);
		$paths = [];
		foreach ($decoded['parameters']['paths'] as $path) {
			$paths[] = (string) realpath(self::CONFIG_DIR . '/' . $path);
		}

		$tmpDir = $scratch->path() . '/' . basename($config);
		if (!$keepCaches) {
			self::removeAllButTheContainer($tmpDir);
		}

		$benchConfig = $tmpDir . '.neon';
		FileSystem::write($benchConfig, Neon::encode([
			'includes' => [$configFile],
			'parameters' => ['tmpDir' => $tmpDir],
		], true));

		$root = (string) realpath(self::ROOT);
		$factory = new ContainerFactory($root);
		$container = $factory->create(
			$tmpDir,
			[$factory->getConfigDirectory() . '/config.level8.neon', ...self::installedExtensionConfigs(), $benchConfig],
			$paths,
			[$root],
			$paths,
			'8',
		);

		$fileFinder = $container->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);
		$files = array_values($fileFinder->findFiles($paths)->getFiles());

		$parser = $container->getService('pathRoutingParser');
		assert($parser instanceof PathRoutingParser);
		$parser->setAnalysedFiles($files);

		return new self($container, $files);
	}

	public function getContainer(): Container
	{
		return $this->container;
	}

	/**
	 * @return list<string>
	 */
	public function getFiles(): array
	{
		return $this->files;
	}

	/** What ResultCacheManager::restore() runs before any file is parsed, the build of Latte's discovery store among it. */
	public function runPreAnalysis(): void
	{
		foreach ($this->container->getExtensionsCollection(ResultCacheMetaExtension::class)->getAll() as $extension) {
			$extension->getHash();
		}
	}

	/**
	 * What CommandHelper includes for phpstan/extension-installer, so the analysis is the one bin/phpstan runs.
	 *
	 * @return list<string>
	 */
	private static function installedExtensionConfigs(): array
	{
		$configs = [];
		foreach (GeneratedConfig::EXTENSIONS as $extension) {
			foreach ($extension['extra']['includes'] as $include) {
				$configs[] = $extension['install_path'] . '/' . $include;
			}
		}

		return $configs;
	}

	private static function removeAllButTheContainer(string $tmpDir): void
	{
		if (!is_dir($tmpDir)) {
			return;
		}

		foreach (Finder::find('*')->in($tmpDir) as $entry) {
			if (basename((string) $entry) !== 'cache') {
				FileSystem::delete((string) $entry);
			}
		}

		if (!is_dir($tmpDir . '/cache')) {
			return;
		}

		foreach (Finder::find('*')->in($tmpDir . '/cache') as $entry) {
			if (basename((string) $entry) !== 'nette.configurator') {
				FileSystem::delete((string) $entry);
			}
		}
	}

}
