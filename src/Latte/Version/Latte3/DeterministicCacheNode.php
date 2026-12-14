<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\PrintContext;
use Nette\Bridges\CacheLatte\Nodes\CacheNode;
use ReflectionProperty;
use function get_object_vars;
use function preg_replace;
use function sprintf;

/**
 * A {cache} node keyed by its position instead of CacheNode::print()'s random key, so the generated code is the
 * same on every compile; a print without the key of its createCache() call stays the vendor's.
 */
final class DeterministicCacheNode extends CacheNode
{

	private const KEY_ARGUMENT_PATTERN = "~(createCache\\((?:\\\$this->global->cacheStorage,\\s*)?)'[^']*'~";

	/**
	 * Copies every property the installed node carries; nette/caching 4.0 prints the end of its last tag range where
	 * 3.x printed $endLine.
	 */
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
