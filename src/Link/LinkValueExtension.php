<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Support\Presenter\UnknownPresenterClass;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use OriPhpstan\Trace\Support\SentText;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function json_encode;
use function strncmp;
use function substr;
use const JSON_THROW_ON_ERROR;

/**
 * One key per question a link asks the presenter mappings, valued by the answers of every container: a mapping or an
 * alias change re-judges only the links whose answer moved.
 */
final class LinkValueExtension implements ResultCacheValueExtension
{

	private const CLASS_PREFIX = 'class:';

	private const NAME_PREFIX = 'name:';

	private const ALIAS_PREFIX = 'alias:';

	private PresenterMappings $mappings;

	public function __construct(PresenterMappings $mappings)
	{
		$this->mappings = $mappings;
	}

	public static function classKey(string $presenter): string
	{
		return SentText::encode(self::CLASS_PREFIX . $presenter);
	}

	public static function nameKey(string $class): string
	{
		return SentText::encode(self::NAME_PREFIX . $class);
	}

	public static function aliasKey(string $alias): string
	{
		return SentText::encode(self::ALIAS_PREFIX . $alias);
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);
		PhpstanRuntimeStubs::ensureLoaded();
		$mappings = $this->mappings->get();
		if ($mappings === null) {
			return 'unknown';
		}

		$answers = [];
		foreach ($mappings as $mapping) {
			if (strncmp($key, self::CLASS_PREFIX, 6) === 0) {
				try {
					$answers[] = $mapping->classOf(substr($key, 6));
				} catch (UnknownPresenterClass $e) {
					$answers[] = ['failure' => $e->getMessage()];
				}
			} elseif (strncmp($key, self::NAME_PREFIX, 5) === 0) {
				$answers[] = $mapping->nameOf(substr($key, 5));
			} elseif (strncmp($key, self::ALIAS_PREFIX, 6) === 0) {
				$answers[] = $mapping->alias(substr($key, 6));
			}
		}

		return json_encode(SentText::encode($answers), JSON_THROW_ON_ERROR);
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
