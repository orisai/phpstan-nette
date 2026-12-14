<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\TemplatePath;
use PHPStan\Cache\CacheStorage;
use function strpos;

/** PHPStan's persistent cache storage minus every entry whose key names a `.latte` path. */
final class LatteReflectionCacheBypass implements CacheStorage
{

	private CacheStorage $inner;

	public function __construct(CacheStorage $inner)
	{
		$this->inner = $inner;
	}

	/**
	 * @return mixed
	 */
	public function load(string $key, string $variableKey)
	{
		if ($this->isLatteDerived($key)) {
			return null;
		}

		return $this->inner->load($key, $variableKey);
	}

	/**
	 * @param mixed $data
	 */
	public function save(string $key, string $variableKey, $data): void
	{
		if ($this->isLatteDerived($key)) {
			return;
		}

		$this->inner->save($key, $variableKey, $data);
	}

	/** Whether a `.latte` path sits anywhere inside the key (`osfsl-<path>-presentSymbols`). */
	private function isLatteDerived(string $key): bool
	{
		return strpos($key, TemplatePath::Extension) !== false;
	}

}
