<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use Nette\DI\Container;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use Throwable;
use function array_map;
use function is_array;
use function realpath;

/**
 * What a configured loader file returns, each file run once: every reader gets its own copy of the containers as the
 * file returned them.
 */
final class ContainerLoader
{

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	/** @var array<string, array{mixed, Throwable|null}> */
	private array $loaded = [];

	public function __construct(?BootstrapFilesLoader $bootstrapFilesLoader = null)
	{
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
	}

	/**
	 * @return mixed
	 * @throws Throwable what the file threw
	 */
	public function load(string $file)
	{
		$path = (string) realpath($file);
		if (!isset($this->loaded[$path])) {
			try {
				$this->loaded[$path] = [$this->run($file), null];
			} catch (Throwable $e) {
				$this->loaded[$path] = [null, $e];
			}
		}

		[$value, $thrown] = $this->loaded[$path];
		if ($thrown !== null) {
			throw $thrown;
		}

		return is_array($value) ? array_map([self::class, 'copy'], $value) : self::copy($value);
	}

	/**
	 * Runs the file, after the bootstrap files: what it loads may need an autoloader only they register.
	 *
	 * @return mixed
	 */
	public function run(string $file)
	{
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		return require $file;
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function copy($value)
	{
		return $value instanceof Container ? clone $value : $value;
	}

}
