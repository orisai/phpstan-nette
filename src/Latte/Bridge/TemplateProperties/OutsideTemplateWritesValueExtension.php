<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Trace\Support\SentText;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function serialize;
use function sha1;
use function strlen;
use function strncmp;
use function substr;

/**
 * What code outside a renderer's render paths writes on its template, by renderer class, and what any template may be
 * given, by the template reading it.
 */
final class OutsideTemplateWritesValueExtension implements ResultCacheValueExtension
{

	private const TEMPLATE_PREFIX = 'template:';

	private OutsideTemplateWrites $writes;

	private TemplateNeighbourhood $neighbourhood;

	public function __construct(OutsideTemplateWrites $writes, TemplateNeighbourhood $neighbourhood)
	{
		$this->writes = $writes;
		$this->neighbourhood = $neighbourhood;
	}

	public static function templateKey(string $relativePath): string
	{
		return self::TEMPLATE_PREFIX . $relativePath;
	}

	public function getValue(string $key): string
	{
		$key = SentText::decode($key);

		if (strncmp($key, self::TEMPLATE_PREFIX, strlen(self::TEMPLATE_PREFIX)) === 0) {
			return $this->templateValue(substr($key, strlen(self::TEMPLATE_PREFIX)));
		}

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

	private function templateValue(string $relativePath): string
	{
		$anywhere = $this->writes->writesAnywhere();
		if ($anywhere !== []) {
			$mentioned = $this->neighbourhood->mentionedVariables($relativePath);
			$anywhere = $mentioned === null ? $anywhere : array_intersect_key($anywhere, $mentioned);
		}

		$customs = [];
		foreach ($this->writes->customsAnywhere() as $type => $names) {
			foreach (array_map('strval', array_keys($names)) as $name) {
				if ($this->neighbourhood->mentions($relativePath, $name)) {
					$customs[$type][$name] = $names[$name];
				}
			}
		}

		$openRender = $this->writes->openRender();

		return sha1(serialize([
			$anywhere,
			$customs,
			$openRender !== null && $this->neighbourhood->renderingRecordsReaching($relativePath) === []
				? $openRender
				: null,
		]));
	}

}
