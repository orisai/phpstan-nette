<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function serialize;
use function sha1;

/** What code outside a renderer's render paths writes on its template, by renderer class. */
final class OutsideTemplateWritesValueExtension implements ResultCacheValueExtension
{

	private OutsideTemplateWrites $writes;

	public function __construct(OutsideTemplateWrites $writes)
	{
		$this->writes = $writes;
	}

	public function getValue(string $key): string
	{
		return sha1(serialize($this->writes->writesOnto($key)));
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
