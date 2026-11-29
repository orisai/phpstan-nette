<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Toolkit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use function dirname;
use function file_put_contents;
use function is_dir;
use function is_file;
use function is_link;
use function mkdir;
use function rmdir;
use function sprintf;
use function unlink;

// The file operations the tests need, without a framework.
final class FileSystem
{

	public static function write(string $file, string $content): void
	{
		self::createDir(dirname($file));
		if (file_put_contents($file, $content) === false) {
			throw new RuntimeException(sprintf('Unable to write "%s".', $file));
		}
	}

	public static function createDir(string $directory): void
	{
		if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
			throw new RuntimeException(sprintf('Unable to create the directory "%s".', $directory));
		}
	}

	public static function delete(string $path): void
	{
		if (is_file($path) || is_link($path)) {
			unlink($path);

			return;
		}

		if (!is_dir($path)) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($iterator as $item) {
			if ($item instanceof SplFileInfo) {
				$item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
			}
		}

		rmdir($path);
	}

}
