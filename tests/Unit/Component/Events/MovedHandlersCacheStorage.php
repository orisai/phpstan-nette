<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events;

use PHPStan\Cache\CacheStorage;
use PHPStan\Cache\MemoryCacheStorage;
use function count;
use function is_array;
use function is_int;

/**
 * Kept appends read back with their handlers one byte further, as facts of a file that no longer match it.
 */
final class MovedHandlersCacheStorage implements CacheStorage
{

	private MemoryCacheStorage $storage;

	public function __construct()
	{
		$this->storage = new MemoryCacheStorage();
	}

	/**
	 * @return mixed|null
	 */
	public function load(string $key, string $variableKey)
	{
		$data = $this->storage->load($key, $variableKey);
		if (!is_array($data)) {
			return $data;
		}

		foreach ($data as $at => $append) {
			if (is_array($append) && count($append) === 7 && is_int($append[5])) {
				$data[$at][5] = $append[5] + 1;
			}
		}

		return $data;
	}

	/**
	 * @param mixed $data
	 */
	public function save(string $key, string $variableKey, $data): void
	{
		$this->storage->save($key, $variableKey, $data);
	}

}
