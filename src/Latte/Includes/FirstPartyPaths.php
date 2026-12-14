<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_unique;
use function array_values;
use function realpath;
use function sort;
use function strlen;
use function strncmp;
use const DIRECTORY_SEPARATOR;
use const SORT_STRING;

/**
 * The first-party boundary of every Latte consumer: which files may be walked, which templates the
 * orphan check may judge, which classes may be renderers.
 */
final class FirstPartyPaths
{

	/** @var list<string> */
	private array $bases;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(array $paths)
	{
		$bases = [];
		foreach ($paths as $path) {
			$real = realpath($path);
			$bases[] = $real === false ? $path : $real;
		}

		$this->bases = $bases;
	}

	/**
	 * The resolved bases as a cache identity, equal for a reordered, duplicated or symlinked declaration.
	 *
	 * @return list<string>
	 */
	public function normalized(): array
	{
		$bases = array_values(array_unique($this->bases));
		sort($bases, SORT_STRING);

		return $bases;
	}

	public function contains(string $file): bool
	{
		$real = realpath($file);
		$file = $real === false ? $file : $real;

		foreach ($this->bases as $base) {
			if ($file === $base || strncmp($file, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) === 0) {
				return true;
			}
		}

		return false;
	}

}
