<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use RuntimeException;

final class FixtureFailingValueExtension implements ResultCacheValueExtension
{

	public function getValue(string $key): string
	{
		throw new RuntimeException('The value cannot be read.');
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
