<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use Throwable;
use function array_intersect_key;
use function get_class;
use function is_array;
use function serialize;
use function sha1;
use function strlen;
use function strncmp;
use function substr;

/** Result cache value of a render-side class: the hash of its render facts. */
final class LatteRenderFactsValueExtension implements ResultCacheValueExtension
{

	private const SITELESS_PREFIX = "siteless\0";

	private const SITE_KEYS = ['line' => true, 'site' => true, 'sites' => true];

	/** What a render context's site slot keeps for the parameter join. */
	private const KEPT_SITE_KEYS = [
		RenderContextFact::PASSED_AT => true,
		RenderContextFact::CALLERS => true,
		RenderContextFact::GENERIC => true,
	];

	private RenderFactsAssembler $renderWalk;

	private PhpFactsCache $renderFactsCache;

	public function __construct(RenderFactsAssembler $renderWalk, PhpFactsCache $renderFactsCache)
	{
		$this->renderWalk = $renderWalk;
		$this->renderFactsCache = $renderFactsCache;
	}

	/**
	 * The key of the class's facts without sites, discovery candidates and probes, for a reader that reports nothing at
	 * the renderer's lines (a template).
	 */
	public static function sitelessKey(string $className): string
	{
		return self::SITELESS_PREFIX . $className;
	}

	public function getValue(string $key): string
	{
		PhpstanRuntimeStubs::ensureLoaded();

		$siteless = strncmp($key, self::SITELESS_PREFIX, strlen(self::SITELESS_PREFIX)) === 0;
		$className = $siteless ? substr($key, strlen(self::SITELESS_PREFIX)) : $key;

		$walk = $this->renderWalk;
		try {
			$facts = $this->renderFactsCache->remember(
				$className,
				static fn (): PhpRenderFacts => $walk->factsFor($className),
			);
		} catch (Throwable $e) { // @codeCoverageIgnoreStart a crash of the render walk, no known input throws
			return 'unavailable:' . get_class($e);
		} // @codeCoverageIgnoreEnd

		if (!$siteless) {
			return $facts->getCanonicalHash();
		}

		$data = $facts->toArray();
		unset($data['discovery']);

		return sha1(serialize(self::withoutSites($data)));
	}

	public function keyToResultCache(string $key): string
	{
		return $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		return $storedKey;
	}

	/**
	 * @param array<mixed> $facts
	 * @return array<mixed>
	 */
	private static function withoutSites(array $facts): array
	{
		$stripped = [];
		foreach ($facts as $key => $value) {
			if (isset(self::SITE_KEYS[$key])) {
				if ($key === 'site' && is_array($value)) {
					$kept = array_intersect_key($value, self::KEPT_SITE_KEYS);
					if ($kept !== []) {
						$stripped[$key] = $kept;
					}
				}

				continue;
			}

			$stripped[$key] = is_array($value) ? self::withoutSites($value) : $value;
		}

		return $stripped;
	}

}
