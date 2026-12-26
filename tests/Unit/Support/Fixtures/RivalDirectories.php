<?php declare(strict_types = 1);

// phpcs:disable Generic.NamingConventions.CamelCapsFunctionName -- the methods PHP calls on a stream wrapper

namespace Tests\OriPhpstan\Nette\Unit\Support\Fixtures;

use function chmod;
use function dirname;
use function fclose;
use function feof;
use function fflush;
use function flock;
use function fopen;
use function fread;
use function fstat;
use function fwrite;
use function is_dir;
use function mkdir;
use function rename;
use function stat;
use function stream_wrapper_register;
use function stream_wrapper_unregister;
use function strlen;
use function substr;
use function unlink;
use const STREAM_META_ACCESS;
use const STREAM_MKDIR_RECURSIVE;

/**
 * Files of a real directory where another process creates every missing directory just before mkdir() does; a recursive
 * mkdir() gives up there, as PHP 7.4's does.
 */
final class RivalDirectories
{

	private const SCHEME = 'rival-directories';

	private static string $root = '';

	/** @var resource|null */
	public $context; // @phpstan-ignore shipmonk.deadProperty.neverRead, shipmonk.deadProperty.neverWritten (PHP sets it on a stream wrapper)

	/** @var resource */
	private $handle;

	/**
	 * @return string the URL of the directory
	 */
	public static function register(string $root): string
	{
		self::$root = $root;
		stream_wrapper_register(self::SCHEME, self::class);

		return self::SCHEME . '://root';
	}

	public static function unregister(): void
	{
		stream_wrapper_unregister(self::SCHEME);
	}

	public function mkdir(string $url, int $mode, int $options): bool
	{
		$path = self::path($url);
		while (($options & STREAM_MKDIR_RECURSIVE) !== 0 && !is_dir(dirname($path))) {
			$path = dirname($path);
		}

		@mkdir($path);

		return false;
	}

	/**
	 * @return array<int|string, int>|false
	 */
	public function url_stat(string $url, int $flags)
	{
		return @stat(self::path($url));
	}

	public function rename(string $from, string $to): bool
	{
		return rename(self::path($from), self::path($to));
	}

	public function unlink(string $url): bool
	{
		return unlink(self::path($url));
	}

	/**
	 * @param mixed $value
	 */
	public function stream_metadata(string $url, int $option, $value): bool
	{
		return $option === STREAM_META_ACCESS && chmod(self::path($url), (int) $value);
	}

	public function stream_open(string $url, string $mode, int $options, ?string &$openedPath): bool
	{
		$handle = @fopen(self::path($url), $mode);
		if ($handle === false) {
			return false;
		}

		$this->handle = $handle;

		return true;
	}

	/**
	 * @param int<1, max> $count
	 * @return string|false
	 */
	public function stream_read(int $count)
	{
		return fread($this->handle, $count);
	}

	public function stream_write(string $data): int
	{
		return (int) fwrite($this->handle, $data);
	}

	public function stream_eof(): bool
	{
		return feof($this->handle);
	}

	public function stream_flush(): bool
	{
		return fflush($this->handle);
	}

	/**
	 * @param int<0, 7> $operation
	 */
	public function stream_lock(int $operation): bool
	{
		return flock($this->handle, $operation);
	}

	/**
	 * @return array<int|string, int>|false
	 */
	public function stream_stat()
	{
		return fstat($this->handle);
	}

	public function stream_close(): void
	{
		fclose($this->handle);
	}

	private static function path(string $url): string
	{
		return self::$root . substr($url, strlen(self::SCHEME . '://root'));
	}

}
