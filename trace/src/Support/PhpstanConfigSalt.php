<?php declare(strict_types = 1);

namespace OriPhpstan\Trace\Support;

use Composer\InstalledVersions;
use FilesystemIterator;
use PHPStan\DependencyInjection\Container;
use PHPStan\Php\PhpVersion;
use PHPStan\Reflection\BetterReflection\SourceStubber\ExtensionVersionProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Throwable;
use function array_key_exists;
use function array_shift;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function ksort;
use function realpath;
use function serialize;
use function sha1;
use function sha1_file;
use function sort;
use function strncmp;
use function strrpos;
use function substr;
use const PHP_VERSION_ID;
use const SORT_REGULAR;
use const SORT_STRING;

// What PHPStan's own result-cache metadata (ResultCacheManager::getMeta()) holds about the configuration types depend
// on, without what names one run (the analysed paths, the environment, the level of output) and without the meta
// extensions, the library's own pre-analysis build among them: the PHPStan and PHP versions, the PHP version analysed
// for, the parameters minus parametersNotInvalidatingCache, the installed packages, the bootstrap, stub and scanned
// files, and the files of the type extensions the configuration registers. Of the loaded PHP extensions only what
// changes a reflection: the extension versions selecting PHPStan's stubs, and the symbols missing from the stubs that
// the configured paths mention (RuntimeOnlySymbols) - a profiler loaded for one run keeps the stores.
final class PhpstanConfigSalt
{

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

	// Sets of paths: a respelling of the same set (order, duplicates, a symlink) is the same configuration.
	private const PATH_SET_PARAMETERS = [
		['paths'],
		['orisai', 'trace', 'testPaths'],
	];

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

	private TokenFactsStore $tokenFacts;

	private RuntimeOnlySymbols $runtimeOnlySymbols;

	/**
	 * @param list<string> $saltFiles files outside the configuration types depend on (the models of traced bodies)
	 * @param list<string> $saltDigests digests of other inputs outside the configuration (the include resolvers)
	 */
	public function __construct(
		Container $container,
		array $saltFiles = [],
		array $saltDigests = [],
		?TokenFactsStore $tokenFacts = null,
		?RuntimeOnlySymbols $runtimeOnlySymbols = null
	)
	{
		$this->container = $container;
		$this->saltFiles = $saltFiles;
		$this->saltDigests = $saltDigests;
		$this->tokenFacts = $tokenFacts ?? new TokenFactsStore();
		$this->runtimeOnlySymbols = $runtimeOnlySymbols ?? new RuntimeOnlySymbols();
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

		foreach (self::PATH_SET_PARAMETERS as $path) {
			self::normalisePaths($parameters, $path);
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
			// @phpstan-ignore phpstanApi.classConstant, phpstanApi.method (the versions selecting the stubs PHPStan reflects internal symbols from)
			'stubExtensionVersions' => $this->container->getByType(ExtensionVersionProvider::class)->getCacheKey(),
			'mentionedRuntimeOnlySymbols' => $this->mentionedRuntimeOnlySymbols(),
			'parameters' => $parameters,
			'installed' => self::installed(),
			'files' => $files,
			'extensionFiles' => $this->extensionFiles(),
			'saltFiles' => self::hashed($this->saltFiles),
			'saltDigests' => $this->saltDigests,
		];
	}

	/**
	 * @return list<string>
	 */
	private function mentionedRuntimeOnlySymbols(): array
	{
		$symbols = $this->runtimeOnlySymbols->names();
		if ($symbols === []) {
			return [];
		}

		$files = [];
		foreach ($this->container->getParameter('paths') as $path) {
			if (!is_string($path)) {
				continue;
			}

			if (is_file($path)) {
				$files[] = $path;
			} elseif (is_dir($path)) {
				$iterator = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
				);
				foreach ($iterator as $file) {
					if (
						$file instanceof SplFileInfo
						&& $file->isFile()
						&& substr(
							$file->getFilename(),
							-4,
						) === '.php'
					) {
						$files[] = $file->getPathname();
					}
				}
			}
		}

		$mentioned = [];
		foreach ($symbols as $symbol) {
			// PHP 7.4 lexes a qualified name in pieces, so a namespaced symbol is looked for by its last one.
			$separator = strrpos($symbol, '\\');
			$name = $separator === false ? $symbol : substr($symbol, $separator + 1);
			foreach ($files as $file) {
				if ($this->tokenFacts->mentions($file, $name)) {
					$mentioned[] = $symbol;

					break;
				}
			}
		}

		return $mentioned;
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
	 * @param list<string> $path
	 */
	private static function normalisePaths(array &$parameters, array $path): void
	{
		$key = array_shift($path);
		if ($key === null || !isset($parameters[$key]) || !is_array($parameters[$key])) {
			return;
		}

		if ($path !== []) {
			self::normalisePaths($parameters[$key], $path);

			return;
		}

		$paths = [];
		foreach ($parameters[$key] as $value) {
			$real = is_string($value) ? realpath($value) : false;
			$paths[] = $real === false ? $value : $real;
		}

		$paths = array_values(array_unique($paths, SORT_REGULAR));
		sort($paths);
		$parameters[$key] = $paths;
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
					if ($file !== false && strncmp($file, 'phar://', 7) !== 0) {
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
