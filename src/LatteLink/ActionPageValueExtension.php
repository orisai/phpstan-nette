<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteLink;

use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function explode;

/** Result cache value of an action without its methods: whether its presenter certainly renders no page for it. */
final class ActionPageValueExtension implements ResultCacheValueExtension
{

	private TemplateActionPages $pages;

	public function __construct(TemplateActionPages $pages)
	{
		$this->pages = $pages;
	}

	public static function key(string $className, string $name, string $action): string
	{
		return SentText::encode($className . "\0" . $name . "\0" . $action);
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);
		PhpstanRuntimeStubs::ensureLoaded();

		[$className, $name, $action] = explode("\0", $key, 3) + ['', '', ''];

		return $this->pages->answer($className, $name, $action) === false ? 'none' : 'page';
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
