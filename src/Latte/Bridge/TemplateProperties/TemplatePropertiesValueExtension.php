<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function serialize;
use function sha1;

// Keyed by a class, valued by what the build answered about it: the states of its template properties and the findings
// at it as a renderer. Both follow from other files - the renderers' traces, the files naming the template class.
final class TemplatePropertiesValueExtension implements ResultCacheValueExtension
{

	private TemplatePropertyStore $store;

	public function __construct(TemplatePropertyStore $store)
	{
		$this->store = $store;
	}

	public function getValue(string $key): string
	{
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
