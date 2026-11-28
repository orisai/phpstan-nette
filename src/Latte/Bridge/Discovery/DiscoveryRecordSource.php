<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;

// The one shared facts seam for every discovery-store consumer (collector, writer, ref resolver):
// all reads go through the envelope-validated cache, so a stale read set or a flipped existence
// probe recomputes the walk exactly once per run regardless of which consumer asks first.
final class DiscoveryRecordSource
{

	private PhpFactsCache $cache;

	private RenderFactsAssembler $walk;

	public function __construct(PhpFactsCache $cache, RenderFactsAssembler $walk)
	{
		$this->cache = $cache;
		$this->walk = $walk;
	}

	public function scriptName(string $file): string
	{
		return $this->walk->scriptName($file);
	}

	public function release(int $keptFiles = 0): void
	{
		$this->walk->release($keptFiles);
	}

	// The facts of a class found without its walk; null for a renderer whose facts are not cached, left to factsFor().
	public function nonRenderingFactsFor(string $className): ?PhpRenderFacts
	{
		$walk = $this->walk;

		return $this->cache->rememberUnlessDeferred(
			$className,
			static fn (): ?PhpRenderFacts => $walk->nonRenderingFactsFor($className),
		);
	}

	public function cachedFactsFor(string $className): ?PhpRenderFacts
	{
		return $this->cache->cached($className);
	}

	public function factsFor(string $className): PhpRenderFacts
	{
		$walk = $this->walk;

		return $this->cache->remember(
			$className,
			static fn (): PhpRenderFacts => $walk->factsFor($className),
		);
	}

}
