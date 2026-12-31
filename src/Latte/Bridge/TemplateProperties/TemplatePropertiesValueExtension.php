<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Trace\Support\SentText;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function serialize;
use function sha1;

/**
 * What the template property build answered about a class, by class: the states of its template properties and the
 * findings at it as a renderer, which follow from other files.
 */
final class TemplatePropertiesValueExtension implements ResultCacheValueExtension
{

	private TemplatePropertyStore $store;

	public function __construct(TemplatePropertyStore $store)
	{
		$this->store = $store;
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);

		return sha1(serialize([$this->store->propertiesOf($key), $this->store->findingsAt($key)]));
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
