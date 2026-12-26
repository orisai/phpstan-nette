<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function dirname;
use function is_dir;
use function mkdir;

/**
 * The directory of a store several processes write, which any of them may be creating at the same time.
 */
final class StoreDirectory
{

	/**
	 * Creates the directory level by level.
	 *
	 * @return bool whether the directory exists now
	 */
	public static function create(string $directory): bool
	{
		if (is_dir($directory)) {
			return true;
		}

		$parent = dirname($directory);
		if ($parent !== $directory && !self::create($parent)) {
			return false;
		}

		// PHP 7.4's recursive mkdir() gives up at a level another process creates first, leaving the levels below missing.
		return @mkdir($directory) || is_dir($directory);
	}

}
