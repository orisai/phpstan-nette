<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\PackageType;
use OriPhpstan\Nette\Support\ProjectInstalledVersions;
use function array_key_exists;
use function file_get_contents;
use function getenv;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function realpath;
use function rtrim;
use function strlen;
use function strncmp;
use const DIRECTORY_SEPARATOR;

// Whether the adds and hand-overs of test code count (ruling of 2026-11-25): component.adds.fromTests, by default not
// in a project (whose tests are probes) and in a library; test code is component.adds.testPaths, by default the
// root package's autoload-dev paths.
final class TestCode
{

	private bool $excluded;

	/** @var list<string> */
	private array $paths = [];

	/** @var array<string, bool> */
	private array $tests = [];

	/**
	 * @param list<string>|null $testPaths
	 */
	public function __construct(
		?bool $fromTests,
		?array $testPaths,
		PackageType $packageType,
		ProjectInstalledVersions $installed,
		string $currentWorkingDirectory
	)
	{
		$this->excluded = !($fromTests ?? $packageType->get() !== PackageType::PROJECT);
		if (!$this->excluded) {
			return;
		}

		if ($testPaths !== null) {
			foreach ($testPaths as $path) {
				$this->add($path, $currentWorkingDirectory);
			}

			return;
		}

		$root = $installed->getRootInstallPath();
		if ($root === null) {
			return;
		}

		$composerFile = getenv('COMPOSER');
		$file = $root . '/' . (is_string($composerFile) && $composerFile !== '' ? $composerFile : 'composer.json');
		if (!is_file($file)) {
			$file = $root . '/composer.json';
		}

		$content = is_file($file) ? file_get_contents($file) : false;
		$composer = $content === false ? null : json_decode($content, true);
		$autoload = is_array($composer) && is_array($composer['autoload-dev'] ?? null) ? $composer['autoload-dev'] : [];
		foreach (['psr-4', 'psr-0', 'classmap', 'files'] as $kind) {
			foreach (is_array($autoload[$kind] ?? null) ? $autoload[$kind] : [] as $paths) {
				foreach (is_array($paths) ? $paths : [$paths] as $path) {
					if (is_string($path)) {
						$this->add($path, $root);
					}
				}
			}
		}
	}

	public function isExcluded(string $file): bool
	{
		if (!$this->excluded || $this->paths === []) {
			return false;
		}

		if (array_key_exists($file, $this->tests)) {
			return $this->tests[$file];
		}

		$real = realpath($file);
		if ($real === false) {
			return $this->tests[$file] = false;
		}

		$test = false;
		foreach ($this->paths as $path) {
			if ($real === $path || strncmp($real, $path . DIRECTORY_SEPARATOR, strlen($path) + 1) === 0) {
				$test = true;

				break;
			}
		}

		return $this->tests[$file] = $test;
	}

	private function add(string $path, string $base): void
	{
		if ($path === '') {
			$path = '.';
		}

		$real = realpath($path[0] === '/' ? $path : rtrim($base, '/\\') . '/' . $path);
		if ($real !== false) {
			$this->paths[] = rtrim($real, '/\\');
		}
	}

}
