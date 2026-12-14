<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use Throwable;
use function bin2hex;
use function dirname;
use function getmypid;
use function random_bytes;
use function realpath;
use function register_shutdown_function;
use function strlen;
use function strpos;
use function substr;
use function sys_get_temp_dir;

/**
 * Unique scratch paths of a test process, removed when the process that asked for them ends.
 */
final class TempDirectory
{

	public const DIRECTORY = 'orisai-phpstan-nette-tests';

	/** @var list<string> */
	private static array $paths = [];

	private static ?int $process = null;

	/**
	 * @return string a path that does not exist yet, under the system temp directory
	 */
	public static function path(string $prefix, string $suffix = ''): string
	{
		return self::register(sys_get_temp_dir() . '/' . self::DIRECTORY, $prefix, $suffix);
	}

	/**
	 * @return string a path that does not exist yet, under the project root
	 */
	public static function inProject(string $prefix, string $suffix = ''): string
	{
		$projectRoot = dirname(__DIR__, 2);
		$realRoot = (string) realpath($projectRoot);
		$temp = (string) realpath(sys_get_temp_dir());
		$parent = strpos($temp, $realRoot . '/') === 0
			? $projectRoot . substr($temp, strlen($realRoot)) . '/' . self::DIRECTORY
			: $projectRoot . '/var/tmp/' . self::DIRECTORY;

		return self::register($parent, $prefix, $suffix);
	}

	private static function register(string $parent, string $prefix, string $suffix): string
	{
		$pid = (int) getmypid();
		if (self::$process !== $pid) {
			self::$process = $pid;
			self::$paths = [];
			register_shutdown_function(static function () use ($pid): void {
				if (getmypid() === $pid) {
					self::removeAll();
				}
			});
		}

		FileSystem::createDir($parent);
		$path = $parent . '/' . $prefix . '-' . $pid . '-' . bin2hex(random_bytes(6)) . $suffix;
		self::$paths[] = $path;

		return $path;
	}

	private static function removeAll(): void
	{
		foreach (self::$paths as $path) {
			try {
				FileSystem::delete($path);
			} catch (Throwable $exception) {
				// a process still writing there must not fail the shutdown of the others
			}
		}

		self::$paths = [];
	}

}
