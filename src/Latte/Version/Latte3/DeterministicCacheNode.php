<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\PrintContext;
use Nette\Bridges\CacheLatte\Nodes\CacheNode;
use ReflectionProperty;
use function get_object_vars;
use function preg_replace;
use function sprintf;

// CacheNode::print() draws a random key per compile; the analysis keys a {cache} tag by its
// position instead, so the generated code is byte-identical across compiles and cacheable. The
// bridge's own print shape is kept whatever the installed version: the key is the first quoted
// argument of its createCache() call (nette/caching >= 3.2: `$this->global->cache->createCache(key,
// ...)`; 3.1: `CacheNode::createCache($this->global->cacheStorage, key, ...)`). A shape without that
// key keeps the vendor print: a random key only costs the compiled code its cacheability.
final class DeterministicCacheNode extends CacheNode
{

	private const KEY_ARGUMENT_PATTERN = "~(createCache\\((?:\\\$this->global->cacheStorage,\\s*)?)'[^']*'~";

	// Every property the installed node carries: nette/caching 4.0 prints the end of its last tag range where 3.x
	// printed $endLine.
	public static function of(CacheNode $node): self
	{
		$deterministic = new self();
		foreach (get_object_vars($node) as $name => $value) {
			(new ReflectionProperty(CacheNode::class, (string) $name))->setValue($deterministic, $value);
		}

		return $deterministic;
	}

	public function print(PrintContext $context): string
	{
		return self::replaceKey(
			parent::print($context),
			sprintf(
				'latte-analysis-cache-%d:%d',
				$this->position !== null ? $this->position->line : 0,
				$this->position !== null ? $this->position->column : 0,
			),
		);
	}

	public static function replaceKey(string $code, string $key): string
	{
		$replaced = preg_replace(self::KEY_ARGUMENT_PATTERN, "\$1'" . $key . "'", $code, 1, $count);

		return $replaced !== null && $count === 1 ? $replaced : $code;
	}

}
