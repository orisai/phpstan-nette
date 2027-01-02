<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\FilePaths;
use OriPhpstan\Trace\Support\FileReplacement;
use PHPStan\File\FileExcluder;
use function array_key_exists;
use function in_array;
use function is_dir;
use function is_file;
use function sha1;
use function sha1_file;
use function sort;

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

	private FileReplacement $replacement;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(
		array $paths,
		string $projectRoot,
		?FileExcluder $scanExcluder = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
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
		return FilePaths::relative($this->projectRoot, $this->replacement->toProject($file));
	}

	public function absolutePath(string $relativePath): string
	{
		if ($this->absolutePaths === null) {
			$this->absolutePaths = [];
			foreach ($this->files() as $file) {
				$this->absolutePaths[$this->relativePath($file)] = $file;
			}
		}

		return $this->absolutePaths[$relativePath]
			?? $this->replacement->toAnalysed($this->projectPath($relativePath));
	}

	/** The path of a file of the project, whether it exists or not, never the one of its temporary copy. */
	public function projectPath(string $relativePath): string
	{
		return FilePaths::absolute($this->projectRoot, $relativePath);
	}

	public function contains(string $file): bool
	{
		return in_array($this->replacement->toAnalysed($file), $this->files(), true);
	}

	/**
	 * A template outside the analysed paths whose header an analysed template may read: it exists, lies inside the
	 * project root and is not excluded from scanning.
	 *
	 * @return string|null the absolute path, null for a template that may not be read
	 */
	public function outsideFile(string $relativePath): ?string
	{
		if (array_key_exists($relativePath, $this->outsideFiles)) {
			return $this->outsideFiles[$relativePath];
		}

		$absolute = $this->replacement->toAnalysed($this->projectPath($relativePath));
		$readable = !FilePaths::isAbsolute($relativePath)
			&& TemplatePath::is($absolute)
			&& is_file($absolute)
			&& !$this->contains($absolute)
			&& !$this->isExcluded($absolute);

		return $this->outsideFiles[$relativePath] = $readable ? $absolute : null;
	}

	public function isExcluded(string $absoluteFile): bool
	{
		return $this->scanExcluder !== null && $this->scanExcluder->isExcludedFromAnalysing($absoluteFile);
	}

	/**
	 * What an analysed template read of an outside template, for the result cache: its content, its absence, or that
	 * it is excluded.
	 */
	public function outsideDigest(string $relativePath): string
	{
		$absolute = $this->replacement->toAnalysed($this->projectPath($relativePath));
		if ($this->isExcluded($absolute)) {
			return 'excluded';
		}

		$hash = !FilePaths::isAbsolute($relativePath) && is_file($absolute) ? sha1_file($absolute) : false;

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
				$pathname = FilePaths::absolute($this->projectRoot, $pathname);
				if ($this->isExcluded($pathname)) {
					continue;
				}

				$files[] = $pathname;
			}
		}

		// FilePaths::relative() silently keeps a path outside projectRoot, breaking the class-name scheme.
		foreach ($files as $file) {
			if (FilePaths::isAbsolute(FilePaths::relative($this->projectRoot, $file))) {
				throw new LogicException(
					'Latte analysis requires cwd = project root; file ' . $file . ' is outside '
					. $this->projectRoot . ' - run phpstan from the repository root.',
				);
			}
		}

		$copy = $this->replacement->getCopy();
		if ($copy !== null && TemplatePath::is($this->replacement->toProject($copy)) && !TemplatePath::is($copy)) {
			throw new LogicException(
				'The temporary copy of a template must be named *.latte to be analysed as one, ' . $copy . ' is not.',
			);
		}

		$files = $this->replacement->analysedFiles($files);
		sort($files);

		return $files;
	}

}
