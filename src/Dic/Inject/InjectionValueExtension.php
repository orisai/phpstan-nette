<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use OriPhpstan\Trace\Support\SentText;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

/**
 * A file judging the inject members of a class depends on what the compiled containers and the first-party
 * callInjects() calls do with them, keyed by the class.
 */
final class InjectionValueExtension implements ResultCacheValueExtension
{

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);
		PhpstanRuntimeStubs::ensureLoaded();

		return $this->injections->answerFor($key)->value();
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
