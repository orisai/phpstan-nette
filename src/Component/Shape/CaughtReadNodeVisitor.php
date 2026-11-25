<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function array_values;

// Marks each child read inside the statements of a try with its catches, whose names are resolved after this visitor
// runs, up to the function-like holding the read: a closure, an arrow function or a class declared inside the try runs
// at another time.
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
