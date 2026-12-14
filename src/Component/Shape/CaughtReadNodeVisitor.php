<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function array_values;

/**
 * Marks each child read in the statements of a try with its catch nodes, whose names are resolved only after this
 * visitor runs; a closure, an arrow function or a class declared inside the try is skipped.
 */
final class CaughtReadNodeVisitor extends NodeVisitorAbstract
{

	public const ATTRIBUTE = 'oriNetteCaughtBy';

	public function enterNode(Node $node): ?Node
	{
		if (!$node instanceof TryCatch || $node->catches === []) {
			return null;
		}

		$traverser = new NodeTraverser();
		$traverser->addVisitor(new CaughtReadMarker(array_values($node->catches)));
		$traverser->traverse($node->stmts);

		return null;
	}

}
