<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects\Legacy;

use PhpParser\Node;
use PhpParser\NodeFinder;
use function array_key_first;
use function array_key_last;
use function count;
use function is_array;

// Syntax facts of a node list kept on the list's first node, so they live as long as the parsed file: a list is the
// same while its first and last nodes and its length are.
final class LegacySyntaxMemo
{

	/**
	 * @template T
	 * @param array<Node> $nodes
	 * @param callable(): T $compute
	 * @return T
	 */
	public static function of(array $nodes, string $key, callable $compute)
	{
		if ($nodes === []) {
			return $compute();
		}

		$first = $nodes[array_key_first($nodes)];
		$last = $nodes[array_key_last($nodes)];
		$memo = $first->getAttribute($key);
		if (is_array($memo) && $memo[0] === $first && $memo[1] === $last && $memo[2] === count($nodes)) {
			return $memo[3];
		}

		$value = $compute();
		$first->setAttribute($key, [$first, $last, count($nodes), $value]);

		return $value;
	}

	/**
	 * @param Node|array<Node> $nodes
	 * @param callable(Node): void $visit
	 */
	public static function walk($nodes, callable $visit): void
	{
		(new NodeFinder())->find($nodes, static function (Node $node) use ($visit): bool {
			$visit($node);

			return false;
		});
	}

}
