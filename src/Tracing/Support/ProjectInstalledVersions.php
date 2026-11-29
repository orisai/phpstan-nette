<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use Composer\InstalledVersions;
use function array_keys;
use function is_string;
use function realpath;
use function strlen;
use function strncmp;

// Composer\InstalledVersions answers from the FIRST registered install that knows a package, and
// PHPStan's phar registers its own bundled dependencies (nette/di, nette/utils, ...) before the
// analysed project's. The install an extension belongs to is the one that lists its package.
final class ProjectInstalledVersions
{

	/** @var array<string, array<string, mixed>> */
	private array $versions;

	private ?string $rootPackage;

	private ?string $rootType;

	private ?string $rootInstallPath;

	/** @var array<string, string>|null */
	private ?array $packageRoots = null;

	/** @var array<string, self> */
	private static array $instances = [];

	/**
	 * @param array<string, array<string, mixed>> $versions
	 */
	private function __construct(
		array $versions,
		?string $rootPackage,
		?string $rootType = null,
		?string $rootInstallPath = null
	)
	{
		$this->versions = $versions;
		$this->rootPackage = $rootPackage;
		$this->rootType = $rootType;
		$this->rootInstallPath = $rootInstallPath;
	}

	// The install listing the package.
	public static function get(string $package): self
	{
		return self::$instances[$package] ??= self::fromRawData(InstalledVersions::getAllRawData(), $package);
	}

	/**
	 * @param list<array{root: array<string, mixed>, versions: array<string, array<string, mixed>>}> $rawData
	 */
	public static function fromRawData(array $rawData, string $package): self
	{
		foreach ($rawData as $install) {
			if (isset($install['versions'][$package])) {
				$rootPackage = $install['root']['name'] ?? null;
				$rootType = $install['root']['type'] ?? null;
				$rootPath = $install['root']['install_path'] ?? null;
				$rootReal = is_string($rootPath) ? realpath($rootPath) : false;

				return new self(
					$install['versions'],
					is_string($rootPackage) ? $rootPackage : null,
					is_string($rootType) ? $rootType : null,
					$rootReal === false ? null : $rootReal,
				);
			}
		}

		return new self([], null);
	}

	// The `type` of the root composer.json, null when it declares none.
	public function getRootType(): ?string
	{
		return $this->rootType;
	}

	// The directory of the root composer.json, null when the install does not name it.
	public function getRootInstallPath(): ?string
	{
		return $this->rootInstallPath;
	}

	public function getVersion(string $package): ?string
	{
		$version = $this->versions[$package]['version'] ?? null;

		return is_string($version) ? $version : null;
	}

	public function getPrettyVersion(string $package): ?string
	{
		$version = $this->versions[$package]['pretty_version'] ?? null;

		return is_string($version) ? $version : null;
	}

	public function getInstallPath(string $package): ?string
	{
		$path = $this->versions[$package]['install_path'] ?? null;

		return is_string($path) ? $path : null;
	}

	public function getReference(string $package): ?string
	{
		$reference = $this->versions[$package]['reference'] ?? null;

		return is_string($reference) ? $reference : null;
	}

	// The installed package whose install root is or holds the path (the deepest one), never the
	// root package: a file of the project itself is first-party.
	public function packageContaining(string $file): ?string
	{
		$real = realpath($file);
		if ($real === false) {
			return null;
		}

		$found = null;
		$foundLength = 0;
		foreach ($this->packageRoots() as $package => $root) {
			$length = strlen($root);
			if ($length > $foundLength && ($real === $root || strncmp($real, $root . '/', $length + 1) === 0)) {
				$found = $package;
				$foundLength = $length;
			}
		}

		return $found;
	}

	/**
	 * @return array<string, string>
	 */
	private function packageRoots(): array
	{
		if ($this->packageRoots !== null) {
			return $this->packageRoots;
		}

		$roots = [];
		foreach (array_keys($this->versions) as $package) {
			$path = $this->getInstallPath($package);
			if ($package === $this->rootPackage || $path === null) {
				continue;
			}

			$real = realpath($path);
			if ($real !== false) {
				$roots[$package] = $real;
			}
		}

		return $this->packageRoots = $roots;
	}

}
