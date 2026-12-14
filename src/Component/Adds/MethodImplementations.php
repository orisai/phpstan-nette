<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use function array_keys;
use function class_exists;
use function constant;
use function count;
use function defined;
use function dirname;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function ltrim;
use function preg_match_all;
use function realpath;
use function rtrim;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;
use function token_get_all;
use const DIRECTORY_SEPARATOR;
use const T_CLASS;
use const T_DOUBLE_COLON;
use const T_NAMESPACE;
use const T_NEW;
use const T_NS_SEPARATOR;
use const T_STRING;
use const T_TRAIT;
use const T_WHITESPACE;

// The files outside first-party code that declare a function-like of a name: every directory and file the registered
// Composer autoloaders load from, less first-party paths, packages that do not relate to the component model and
// prefixes whose classes add nothing (nette/*, the library). Read once per process, by a plain search of each file.
final class MethodImplementations
{

	private const SKIPPED_PREFIXES = ['Nette\\', 'OriPhpstan\\Nette\\'];

	private ComponentModelPackages $packages;

	/** @var list<string> */
	private array $firstParty;

	/** @var array<string, list<string>>|null */
	private ?array $files = null;

	/** @var array<string, list<string>> */
	private array $classes = [];

	/** @var list<string>|null */
	private ?array $unrelated = null;

	/**
	 * @param list<string> $firstParty real paths
	 */
	public function __construct(ComponentModelPackages $packages, array $firstParty)
	{
		$this->packages = $packages;
		$this->firstParty = $firstParty;
	}

	/**
	 * @return list<string>
	 */
	public function filesDeclaring(string $method): array
	{
		if ($this->files === null) {
			$this->files = [];
			foreach (array_keys($this->sources()) as $file) {
				$file = (string) $file;
				$content = @file_get_contents($file);
				if (
					!is_string($content)
					|| preg_match_all(
						'~\bfunction\s+&?\s*([a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)\s*\(~',
						$content,
						$m,
					) === 0
				) {
					continue;
				}

				foreach ($m[1] as $name) {
					$name = strtolower($name);
					if (!in_array($file, $this->files[$name] ?? [], true)) {
						$this->files[$name][] = $file;
					}
				}
			}
		}

		return $this->files[strtolower($method)] ?? [];
	}

	// The named classes and traits a file declares.

	/**
	 * @return list<string>
	 */
	public function classesIn(string $file): array
	{
		if (isset($this->classes[$file])) {
			return $this->classes[$file];
		}

		$classes = [];
		$namespace = '';
		$content = @file_get_contents($file);
		$tokens = is_string($content) ? token_get_all($content) : [];
		$count = count($tokens);
		$previous = null;
		$qualified = defined('T_NAME_QUALIFIED') ? constant('T_NAME_QUALIFIED') : -1;
		for ($i = 0; $i < $count; $i++) {
			$token = $tokens[$i];
			if (!is_array($token) || $token[0] === T_WHITESPACE) {
				if (!is_array($token)) {
					$previous = $token;
				}

				continue;
			}

			if ($token[0] === T_NAMESPACE) {
				$namespace = '';
				for ($i++; $i < $count; $i++) {
					$part = $tokens[$i];
					if (!is_array($part)) {
						break;
					}

					if (in_array($part[0], [T_STRING, T_NS_SEPARATOR, $qualified], true)) {
						$namespace .= $part[1];
					}
				}

				$namespace = ltrim($namespace, '\\');
				$previous = null;

				continue;
			}

			if (
				in_array($token[0], [T_CLASS, T_TRAIT], true)
				&& !(is_array($previous) && in_array($previous[0], [T_NEW, T_DOUBLE_COLON], true))
			) {
				for ($j = $i + 1; $j < $count; $j++) {
					if (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
						continue;
					}

					if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
						$classes[] = ($namespace === '' ? '' : $namespace . '\\') . $tokens[$j][1];
					}

					break;
				}
			}

			$previous = $token;
		}

		return $this->classes[$file] = $classes;
	}

	/**
	 * @return array<true>
	 */
	private function sources(): array
	{
		$sources = [];
		if (!class_exists(ClassLoader::class)) {
			return $sources; // @codeCoverageIgnore a PHPStan run without Composer's class loader
		}

		foreach (ClassLoader::getRegisteredLoaders() as $vendorDir => $loader) {
			if (strncmp($vendorDir, 'phar://', 7) === 0) {
				continue;
			}

			foreach ($loader->getClassMap() as $class => $file) {
				if (!$this->skippedPrefix($class)) {
					$this->addFile($sources, $file);
				}
			}

			foreach ([$loader->getPrefixesPsr4(), $loader->getPrefixes()] as $prefixes) {
				foreach ($prefixes as $prefix => $dirs) {
					if ($this->skippedPrefix($prefix)) {
						continue;
					}

					foreach ($dirs as $dir) {
						$this->addDirectory($sources, $dir);
					}
				}
			}

			foreach ([$loader->getFallbackDirsPsr4(), $loader->getFallbackDirs()] as $dirs) {
				foreach ($dirs as $dir) {
					$this->addDirectory($sources, $dir);
				}
			}
		}

		return $sources;
	}

	private function skippedPrefix(string $class): bool
	{
		foreach (self::SKIPPED_PREFIXES as $prefix) {
			if (strncmp($class, $prefix, strlen($prefix)) === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<true> $sources
	 */
	private function addFile(array &$sources, string $file): void
	{
		$real = realpath($file);
		if ($real !== false && !isset($sources[$real]) && is_file($real) && $this->scanned($real)) {
			$sources[$real] = true;
		}
	}

	/**
	 * @param array<true> $sources
	 */
	private function addDirectory(array &$sources, string $dir): void
	{
		$real = realpath($dir);
		if ($real === false || !is_dir($real) || !$this->scanned($real)) {
			return;
		}

		try {
			$iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
				fn (SplFileInfo $file): bool => $file->isDir()
					? $this->scanned($file->getPathname())
					: substr($file->getFilename(), -4) === '.php',
			));
			foreach ($iterator as $file) {
				$path = $file->getPathname();
				if (!isset($sources[$path])) {
					$sources[$path] = true;
				}
			}
		} catch (Throwable $e) { // @codeCoverageIgnore an unreadable or vanishing directory under an autoload root
			return; // @codeCoverageIgnore an unreadable or vanishing directory under an autoload root
		}
	}

	private function scanned(string $path): bool
	{
		$path = rtrim($path, '/\\');
		foreach ($this->firstParty as $firstParty) {
			if (
				$path === $firstParty
				|| strncmp(
					$path,
					$firstParty . DIRECTORY_SEPARATOR,
					strlen($firstParty) + 1,
				) === 0
			) {
				return false;
			}
		}

		if ($path === dirname(__DIR__, 2)) {
			return false;
		}

		foreach ($this->unrelated ??= $this->packages->unrelatedRoots() as $root) {
			if ($path === $root || strncmp($path, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0) {
				return false;
			}
		}

		return true;
	}

}
