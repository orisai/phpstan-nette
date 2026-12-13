<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

// Keyed by a method name, valued by the sites of its calls (MethodCallIndex::sitesOf()), so the facts of a method whose
// template parameter is joined over its callers depend on every file calling it: a call appearing, going away or moving
// to another body changes it.
final class MethodCallsValueExtension implements ResultCacheValueExtension
{

	private MethodCallIndex $index;

	public function __construct(MethodCallIndex $index)
	{
		$this->index = $index;
	}

	public function getValue(string $key): string
	{
		return $this->index->valueOf($key);
	}

	public function keyToResultCache(string $key): string
	{
		return $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		return $storedKey;
	}

}
