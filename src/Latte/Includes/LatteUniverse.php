<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\TemplatePath;
use PHPStan\File\FileExcluder;
use function array_key_exists;
use function in_array;
use function is_dir;
use function is_file;
use function sha1;
use function sha1_file;
use function sort;
use function strlen;
use function substr_compare;

final class LatteUniverse
{

	/** @var list<string> */
	private array $paths;

	private string $projectRoot;

	private ?FileExcluder $scanExcluder;

	/** @var list<string>|null */
	private ?array $files = null;

	/** @var array<string, string>|null */
	private ?array $contentHashes = null;

	/** @var array<string, string>|null */
	private ?array $absolutePaths = null;

	/** @var array<string, string|null> */
	private array $outsideFiles = [];

	/**
	 * @param list<string> $paths
	 */
	public function __construct(array $paths, string $projectRoot, ?FileExcluder $scanExcluder = null)
	{
		$this->paths = $paths;
		$this->projectRoot = $projectRoot;
		$this->scanExcluder = $scanExcluder;
	}

	/**
	 * @return list<string>
	 */
	public function files(): array
	{
		if ($this->files === null) {
			$this->files = $this->findLatteFiles();
		}

		return $this->files;
	}

	/**
	 * @return array<string, string>
	 */
	public function contentHashes(): array
	{
		if ($this->contentHashes === null) {
			$hashes = [];
			foreach ($this->files() as $file) {
				$hash = sha1_file($file);
				$hashes[$file] = $hash === false ? sha1($file) : $hash;
			}

			$this->contentHashes = $hashes;
		}

		return $this->contentHashes;
	}

	public function relativePath(string $file): string
	{
		return ProjectRelativePath::relativize($this->projectRoot, $file);
	}

	public function absolutePath(string $relativePath): string
	{
		if ($this->absolutePaths === null) {
			$this->absolutePaths = [];
			foreach ($this->files() as $file) {
				$this->absolutePaths[$this->relativePath($file)] = $file;
			}
		}

		return $this->absolutePaths[$relativePath] ?? $this->projectRoot . '/' . $relativePath;
	}

	public function projectRoot(): string
	{
		return $this->projectRoot;
	}

	public function contains(string $file): bool
	{
		return in_array($file, $this->files(), true);
	}

	// A template outside the analysed paths whose header an analysed template may read: it exists, lies inside the
	// project root and is not excluded from scanning, as PHPStan reads a class outside its paths but never one it
	// excludes.
	public function outsideFile(string $relativePath): ?string
	{
		if (array_key_exists($relativePath, $this->outsideFiles)) {
			return $this->outsideFiles[$relativePath];
		}

		$absolute = $this->projectRoot . '/' . $relativePath;
		$readable = TemplatePath::is($absolute)
			&& is_file($absolute)
			&& !$this->contains($absolute)
			&& !$this->isExcluded($absolute);

		return $this->outsideFiles[$relativePath] = $readable ? $absolute : null;
	}

	public function isExcluded(string $absoluteFile): bool
	{
		return $this->scanExcluder !== null && $this->scanExcluder->isExcludedFromAnalysing($absoluteFile);
	}

	// What an analysed template read of an outside template, for the result cache: its content, its absence, or that
	// it is excluded.
	public function outsideDigest(string $relativePath): string
	{
		$absolute = $this->projectRoot . '/' . $relativePath;
		if ($this->isExcluded($absolute)) {
			return 'excluded';
		}

		$hash = is_file($absolute) ? sha1_file($absolute) : false;

		return $hash === false ? 'absent' : $hash;
	}

	/**
	 * @return list<string>
	 */
	private function findLatteFiles(): array
	{
		$files = [];
		foreach ($this->paths as $path) {
			if (is_file($path)) {
				if (TemplatePath::is($path) && !$this->isExcluded($path)) {
					$files[] = $path;
				}

				continue;
			}

			if (!is_dir($path)) {
				continue;
			}

			foreach (Finder::findFiles('*.latte')->from($path) as $pathname => $fileInfo) {
				if ($this->isExcluded($pathname)) {
					continue;
				}

				$files[] = $pathname;
			}
		}

		// A file outside projectRoot makes ProjectRelativePath::relativize()'s str_replace() a
		// silent no-op, collapsing the whole class-name scheme; fail loud instead.
		$prefix = $this->projectRoot . '/';
		foreach ($files as $file) {
			if (substr_compare($file, $prefix, 0, strlen($prefix)) !== 0) {
				throw new LogicException(
					'Latte analysis requires cwd = project root; file ' . $file . ' is outside '
					. $this->projectRoot . ' - run phpstan from the repository root.',
				);
			}
		}

		sort($files);

		return $files;
	}

}
