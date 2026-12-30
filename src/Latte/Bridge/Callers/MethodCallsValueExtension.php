<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Support\SentText;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

/**
 * The sites of the calls of a method name, the value the facts of a method joining its template parameter over its
 * callers depend on.
 */
final class MethodCallsValueExtension implements ResultCacheValueExtension
{

	private MethodCallIndex $index;

	public function __construct(MethodCallIndex $index)
	{
		$this->index = $index;
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);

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
