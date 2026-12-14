<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Metadata;

use FilesystemIterator;
use OriPhpstan\Nette\Dic\DeadCode\ContainerUsageExtractor;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use function array_keys;
use function file_get_contents;
use function implode;
use function is_dir;
use function is_file;
use function ksort;
use function preg_match_all;
use function sha1;
use function sha1_file;
use function strtolower;
use function substr;

/**
 * With a container loader the method names the compiled containers call on the objects they create; without one, a
 * conservative identifier scan of the `.neon` files under the analysed and first-party paths.
 */
final class ConfiguredMethodNames implements ConfiguredCalls
{

	private MultiContainerRegistry $registry;

	private ContainerUsageExtractor $extractor;

	/** @var list<string> */
	private array $paths;

	/** @var array<string, true>|null */
	private ?array $names = null;

	/**
	 * @param list<string> $analysedPaths
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		MultiContainerRegistry $registry,
		ContainerUsageExtractor $extractor,
		array $analysedPaths,
		array $firstPartyPaths
	)
	{
		$this->registry = $registry;
		$this->extractor = $extractor;
		$this->paths = [...$analysedPaths, ...$firstPartyPaths];
	}

	public function methodNames(): array
	{
		return $this->names ??= $this->read();
	}

	public function digest(): string
	{
		try {
			$files = $this->registry->isActive() ? $this->registry->getContainerFilePaths() : null;
		} catch (Throwable $e) {
			$files = null;
		}

		$hashes = [];
		foreach ($files ?? array_keys($this->neonFiles()) as $file) {
			$hashes[] = $file . '=' . (is_file($file) ? sha1_file($file) : '');
		}

		return ($files === null ? 'neon:' : 'containers:') . sha1(implode("\n", $hashes));
	}

	/**
	 * @return array<string, true>
	 */
	private function read(): array
	{
		$names = [];
		try {
			$active = $this->registry->isActive();
			foreach ($active ? $this->registry->getContainerFilePaths() : [] as $file) {
				foreach ($this->extractor->extractFromFile($file) as $methods) {
					foreach ($methods as $method => $_) {
						$names[strtolower($method)] = true;
					}
				}
			}
		} catch (Throwable $e) {
			$active = false;
		}

		if (!$active) {
			foreach (array_keys($this->neonFiles()) as $file) {
				$content = file_get_contents($file);
				if ($content !== false && preg_match_all('~[A-Za-z_][A-Za-z0-9_]*~', $content, $matches) > 0) {
					foreach ($matches[0] as $name) {
						$names[strtolower($name)] = true;
					}
				}
			}
		}

		ksort($names);

		return $names;
	}

	/**
	 * @return array<string, true>
	 */
	private function neonFiles(): array
	{
		$files = [];
		foreach ($this->paths as $path) {
			if (is_file($path)) {
				if (substr($path, -5) === '.neon') {
					$files[$path] = true;
				}

				continue;
			}

			if (!is_dir($path)) {
				continue;
			}

			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
			);
			foreach ($iterator as $file) {
				if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'neon') {
					$files[$file->getPathname()] = true;
				}
			}
		}

		ksort($files);

		return $files;
	}

}
