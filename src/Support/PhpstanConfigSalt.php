<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use Composer\InstalledVersions;
use PHPStan\DependencyInjection\Container;
use PHPStan\Php\PhpVersion;
use ReflectionClass;
use Throwable;
use function array_diff;
use function array_key_exists;
use function array_shift;
use function array_slice;
use function count;
use function get_loaded_extensions;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function ksort;
use function serialize;
use function sha1;
use function sha1_file;
use function sort;
use function str_starts_with;
use const PHP_VERSION_ID;
use const SORT_STRING;

// What PHPStan's own result-cache metadata (ResultCacheManager::getMeta()) holds about the configuration types depend
// on, without what names one run (the analysed paths, the environment, the level of output) and without the meta
// extensions, the library's own pre-analysis build among them: the PHPStan and PHP versions, the PHP version analysed
// for, the loaded PHP extensions, the parameters minus parametersNotInvalidatingCache, the installed packages, the
// bootstrap, stub and scanned files, and the files of the type extensions the configuration registers.
final class PhpstanConfigSalt
{

	private const EXTENSIONS_NOT_INVALIDATING = ['xdebug', 'blackfire', 'phpstan_turbo', 'pcov', 'tally_hooks'];

	private const RUN_PARAMETERS = [
		'analysedPaths',
		'analysedPathsFromConfig',
		'additionalConfigFiles',
		'allConfigFiles',
		'cliAutoloadFile',
		'currentWorkingDirectory',
		'debugMode',
		'env',
		'generateBaselineFile',
		'productionMode',
		'rootDir',
		'singleReflectionFile',
		'singleReflectionInsteadOfFile',
		'tmpDir',
		'resultCachePath',
		'tempDir',
	];

	private const FILE_PARAMETERS = ['bootstrapFiles', 'stubFiles', 'scanFiles'];

	private const EXTENSION_TAGS = [
		'phpstan.broker.dynamicMethodReturnTypeExtension',
		'phpstan.broker.dynamicStaticMethodReturnTypeExtension',
		'phpstan.broker.dynamicFunctionReturnTypeExtension',
		'phpstan.broker.operatorTypeSpecifyingExtension',
		'phpstan.broker.unaryOperatorTypeSpecifyingExtension',
		'phpstan.broker.expressionTypeResolverExtension',
		'phpstan.broker.propertiesClassReflectionExtension',
		'phpstan.broker.methodsClassReflectionExtension',
		'phpstan.broker.allowedSubTypesClassReflectionExtension',
		'phpstan.typeSpecifier.functionTypeSpecifyingExtension',
		'phpstan.typeSpecifier.methodTypeSpecifyingExtension',
		'phpstan.typeSpecifier.staticMethodTypeSpecifyingExtension',
		'phpstan.phpDoc.typeNodeResolverExtension',
		'phpstan.stubFilesExtension',
	];

	private Container $container;

	private ?string $salt = null;

	/** @var list<string> */
	private array $saltFiles;

	/** @var list<string> */
	private array $saltDigests;

	/**
	 * @param list<string> $saltFiles files outside the configuration types depend on (the models of traced bodies)
	 * @param list<string> $saltDigests digests of other inputs outside the configuration (the include resolvers)
	 */
	public function __construct(Container $container, array $saltFiles = [], array $saltDigests = [])
	{
		$this->container = $container;
		$this->saltFiles = $saltFiles;
		$this->saltDigests = $saltDigests;
	}

	public function get(): string
	{
		return $this->salt ??= sha1(serialize($this->components()));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function components(): array
	{
		$extensions = array_diff(get_loaded_extensions(), self::EXTENSIONS_NOT_INVALIDATING);
		sort($extensions, SORT_STRING);

		$parameters = $this->container->getParameters();
		foreach (self::RUN_PARAMETERS as $name) {
			unset($parameters[$name]);
		}

		$notInvalidating = $parameters['parametersNotInvalidatingCache'] ?? [];
		if (is_array($notInvalidating)) {
			foreach ($notInvalidating as $path) {
				$path = is_array($path) ? $path : [$path];
				if (count($path) >= 2 && $path[0] === 'parameters') {
					self::without($parameters, array_slice($path, 1));
				}
			}
		}

		ksort($parameters, SORT_STRING);

		$files = [];
		foreach (self::FILE_PARAMETERS as $name) {
			foreach ($this->container->getParameter($name) as $file) {
				if (is_string($file)) {
					$files[$file] = is_file($file) ? sha1_file($file) : null;
				}
			}
		}

		ksort($files, SORT_STRING);

		return [
			'php' => PHP_VERSION_ID,
			'phpVersionForAnalysis' => $this->container->getByType(PhpVersion::class)->getVersionId(),
			'phpExtensions' => $extensions,
			'parameters' => $parameters,
			'installed' => self::installed(),
			'files' => $files,
			'extensionFiles' => $this->extensionFiles(),
			'saltFiles' => self::hashed($this->saltFiles),
			'saltDigests' => $this->saltDigests,
		];
	}

	/**
	 * @param list<string> $files
	 * @return array<string, string>
	 */
	private static function hashed(array $files): array
	{
		$hashes = [];
		foreach ($files as $file) {
			$hashes[$file] = is_file($file) ? (string) sha1_file($file) : '';
		}

		ksort($hashes);

		return $hashes;
	}

	/**
	 * @param array<mixed> $parameters
	 * @param array<mixed> $path
	 */
	private static function without(array &$parameters, array $path): void
	{
		$key = array_shift($path);
		if ((!is_string($key) && !is_int($key)) || !array_key_exists($key, $parameters)) {
			return;
		}

		if ($path === []) {
			unset($parameters[$key]);
		} elseif (is_array($parameters[$key])) {
			self::without($parameters[$key], $path);
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private static function installed(): array
	{
		$installs = [];
		foreach (InstalledVersions::getAllRawData() as $install) {
			$root = $install['root']['name'];
			$versions = $install['versions'];
			if (array_key_exists($root, $versions)) {
				unset($versions[$root]);
			}

			ksort($versions, SORT_STRING);
			$installs[] = $versions;
		}

		return $installs;
	}

	/**
	 * @return array<string, string|false>
	 */
	private function extensionFiles(): array
	{
		$files = [];
		foreach (self::EXTENSION_TAGS as $tag) {
			try {
				$services = $this->container->getServicesByTag($tag);
			} catch (Throwable $e) {
				continue;
			}

			foreach ($services as $service) {
				$class = new ReflectionClass($service);
				do {
					$file = $class->getFileName();
					if ($file !== false && !str_starts_with($file, 'phar://')) {
						$files[$file] ??= sha1_file($file);
					}

					$class = $class->getParentClass();
				} while ($class !== false);
			}
		}

		ksort($files, SORT_STRING);

		return $files;
	}

}
