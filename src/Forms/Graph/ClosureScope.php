<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use PhpParser\Node;

final class ClosureScope
{

	private function __construct()
	{
	}

	/**
	 * @param array<Node>|Node $nodes
	 * @return array<int, true>
	 */
	public static function innerNodeIds($nodes): array
	{
		return (new FunctionNodes($nodes instanceof Node ? [$nodes] : $nodes))->innerIds;
	}

}
