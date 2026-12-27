<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function array_unique;
use function array_values;
use function realpath;
use function sort;
use const SORT_STRING;

/**
 * Declared paths as a store keys on them, equal for a reordered, duplicated or symlinked declaration.
 */
final class PathsIdentity
{

	/**
	 * @param list<string> $paths
	 * @return list<string>
	 */
	public static function of(array $paths): array
	{
		$bases = [];
		foreach ($paths as $path) {
			$real = realpath($path);
			$bases[] = $real === false ? $path : $real;
		}

		$bases = array_values(array_unique($bases));
		sort($bases, SORT_STRING);

		return $bases;
	}

}
