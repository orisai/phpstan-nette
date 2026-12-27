<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function is_dir;
use function is_file;
use function realpath;
use function strpos;

/**
 * The file system asked about a path the analysed code writes, which may hold a null byte and then names nothing.
 */
final class NamedPath
{

	/**
	 * @return string|null null where nothing exists at the path
	 */
	public static function real(string $path): ?string
	{
		$real = self::isPossible($path) ? realpath($path) : false;

		return $real === false ? null : $real;
	}

	public static function isFile(string $path): bool
	{
		return self::isPossible($path) && is_file($path);
	}

	public static function isDirectory(string $path): bool
	{
		return self::isPossible($path) && is_dir($path);
	}

	public static function isPossible(string $path): bool
	{
		return strpos($path, "\0") === false;
	}

}
