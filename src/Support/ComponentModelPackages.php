<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use Composer\Autoload\ClassLoader;
use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;
use function array_key_exists;
use function array_keys;
use function class_exists;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function ksort;
use function realpath;
use function serialize;
use function sha1;
use function strlen;
use function strncmp;

// Whether an installed package may work with components: it, or a package that replaces or provides it, reaches
// nette/component-model through `require`, `require-dev` or `conflict`, transitively over `require` (ruling of
// 2026-11-25). Read from the analysed project's vendor/composer/installed.json, once per process; a file of a package
// that does not relate is no possible adder. The root package, PHP's own code and a file of no package are not judged.
final class ComponentModelPackages
{

	private const COMPONENT_MODEL = 'nette/component-model';

	/** @var array<string, array{list<string>, list<string>}> */
	private array $packages = [];

	/** @var array<string, list<string>> */
	private array $aliases = [];

	/** @var array<string, string> */
	private array $roots = [];

	/** @var array<string, bool> */
	private array $relates = [];

	/** @var array<string, string|null> */
	private array $files = [];

	private ?string $digest = null;

	/**
	 * @param array<mixed> $installed
	 */
	private function __construct(array $installed, string $vendorComposerDir)
	{
		$packages = $installed['packages'] ?? $installed;
		foreach (is_array($packages) ? $packages : [] as $package) {
			if (!is_array($package) || !is_string($package['name'] ?? null)) {
				continue;
			}

			$name = $package['name'];
			$direct = [];
			foreach (['require', 'require-dev', 'conflict'] as $section) {
				foreach (array_keys(is_array($package[$section] ?? null) ? $package[$section] : []) as $dependency) {
					$direct[] = (string) $dependency;
				}
			}

			$required = [];
			foreach (array_keys(is_array($package['require'] ?? null) ? $package['require'] : []) as $dependency) {
				$required[] = (string) $dependency;
			}

			$this->packages[$name] = [$direct, $required];
			foreach (['replace', 'provide'] as $section) {
				foreach (array_keys(is_array($package[$section] ?? null) ? $package[$section] : []) as $alias) {
					$this->aliases[(string) $alias][] = $name;
				}
			}

			$path = $package['install-path'] ?? null;
			$real = is_string($path) ? realpath($vendorComposerDir . '/' . $path) : false;
			if ($real !== false) {
				$this->roots[$name] = $real;
			}
		}
	}

	public static function fromInstalledJson(string $file): self
	{
		$content = is_file($file) ? file_get_contents($file) : false;
		$installed = $content === false ? null : json_decode($content, true);

		return new self(is_array($installed) ? $installed : [], dirname($file));
	}

	// The install listing this extension, as ProjectInstalledVersions finds it; none known reads as no package.
	public static function fromProject(): self
	{
		if (class_exists(ClassLoader::class)) {
			foreach (array_keys(ClassLoader::getRegisteredLoaders()) as $vendorDir) {
				if (strncmp($vendorDir, 'phar://', 7) === 0 || !is_file($vendorDir . '/composer/installed.php')) {
					continue;
				}

				$installed = require $vendorDir . '/composer/installed.php';
				if (is_array($installed) && isset($installed['versions'][ProjectInstalledVersions::PACKAGE])) {
					return self::fromInstalledJson($vendorDir . '/composer/installed.json');
				}
			}
		}

		return new self([], '');
	}

	public function relates(string $package): bool
	{
		return $this->relates[$package] ??= $this->reaches($package, []);
	}

	// Whether code of the file may add a child: false only for a file of an installed package that does not relate.
	public function mayAdd(string $file): bool
	{
		$package = $this->packageOf($file);

		return $package === null || $this->relates($package);
	}

	public function packageOf(string $file): ?string
	{
		if (array_key_exists($file, $this->files)) {
			return $this->files[$file];
		}

		$real = strncmp($file, 'phar://', 7) === 0 ? false : realpath($file);
		if ($real === false) {
			return $this->files[$file] = null;
		}

		$found = null;
		$foundLength = 0;
		foreach ($this->roots as $package => $root) {
			$length = strlen($root);
			if ($length > $foundLength && strncmp($real, $root . '/', $length + 1) === 0) {
				$found = $package;
				$foundLength = $length;
			}
		}

		return $this->files[$file] = $found;
	}

	/**
	 * @return list<string>
	 */
	public function unrelatedRoots(): array
	{
		$roots = [];
		foreach ($this->roots as $package => $root) {
			if (!$this->relates($package)) {
				$roots[] = $root;
			}
		}

		return $roots;
	}

	// The packages that do not relate, which a judgement depends on.
	public function digest(): string
	{
		if ($this->digest !== null) {
			return $this->digest;
		}

		$unrelated = [];
		foreach (array_keys($this->roots) as $package) {
			if (!$this->relates($package)) {
				$unrelated[$package] = $this->roots[$package];
			}
		}

		ksort($unrelated);

		return $this->digest = sha1(serialize($unrelated));
	}

	/**
	 * @param array<string, true> $visiting
	 */
	private function reaches(string $package, array $visiting): bool
	{
		if ($package === self::COMPONENT_MODEL) {
			return true;
		}

		if (isset($visiting[$package])) {
			return false;
		}

		$visiting[$package] = true;
		$names = isset($this->packages[$package]) ? [$package] : ($this->aliases[$package] ?? []);
		foreach ($names as $name) {
			[$direct, $required] = $this->packages[$name];
			foreach ($direct as $dependency) {
				if ($dependency === self::COMPONENT_MODEL) {
					return true;
				}
			}

			foreach ($this->aliases[self::COMPONENT_MODEL] ?? [] as $provider) {
				if ($provider === $name) {
					return true;
				}
			}

			foreach ($required as $dependency) {
				if ($this->relates[$dependency] ?? $this->reaches(
					$dependency,
					$visiting,
				)) {
					return true;
				}
			}
		}

		return false;
	}

}
