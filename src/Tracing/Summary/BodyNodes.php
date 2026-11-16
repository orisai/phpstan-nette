<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Summary;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use function is_array;

// The nodes of a body that belong to it: a function or class declared inside it is a body of its own.
final class BodyNodes
{

	private function __construct()
	{
	}

	/**
	 * @param array<Node> $nodes
	 * @param callable(Node): bool $filter
	 * @return list<Node>
	 */
	public static function find(array $nodes, callable $filter): array
	{
		$found = [];
		self::collect($nodes, $filter, $found);

		return $found;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param callable(Node): bool $filter
	 * @param list<Node> $found
	 */
	private static function collect(array $nodes, callable $filter, array &$found): void
	{
		foreach ($nodes as $node) {
			if (!$node instanceof Node || $node instanceof Function_ || $node instanceof ClassLike) {
				continue;
			}

			if ($filter($node)) {
				$found[] = $node;
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				if ($sub instanceof Node) {
					self::collect([$sub], $filter, $found);
				} elseif (is_array($sub)) {
					self::collect($sub, $filter, $found);
				}
			}
		}
	}

}
