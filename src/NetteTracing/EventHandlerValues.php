<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function get_class;
use function sha1;
use function strrpos;
use function substr;

// Keyed by a class and an event, valued by what every EventHandlerSource answers for them, so a trace firing the event
// depends on the handlers appended anywhere, not only in the files it read: an append appearing, going away or reaching
// another class changes it.
final class EventHandlerValues implements ResultCacheValueExtension
{

	/** @var list<EventHandlerSource> */
	private array $sources;

	/**
	 * @param list<EventHandlerSource> $sources
	 */
	public function __construct(array $sources)
	{
		$this->sources = $sources;
	}

	public static function key(string $className, string $event): string
	{
		return $className . '::' . $event;
	}

	/**
	 * @param list<EventHandlerSource> $sources
	 */
	public static function of(array $sources, string $className, string $event): string
	{
		$value = '';
		foreach ($sources as $source) {
			$value .= get_class($source) . "\0" . $source->handlersValue($className, $event) . "\0";
		}

		return sha1($value);
	}

	public function getValue(string $key): string
	{
		$separator = strrpos($key, '::');
		if ($separator === false) {
			return '';
		}

		return self::of($this->sources, substr($key, 0, $separator), substr($key, $separator + 2));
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
