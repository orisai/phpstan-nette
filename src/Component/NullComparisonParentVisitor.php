<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\NodeVisitorAbstract;

/**
 * Tags each side of a `=== null` or `!== null` comparison with the parent BinaryOp under a custom attribute, so that
 * rules can fold the comparison, e.g. `$container->getComponent('x', false) !== null` -> `isset($container['x'])`.
 */
final class NullComparisonParentVisitor extends NodeVisitorAbstract
{

	public const AttributeName = 'appNullComparisonParent';

	public function enterNode(Node $node): ?Node
	{
		if (!$node instanceof Identical && !$node instanceof NotIdentical) {
			return null;
		}

		if (self::isNullLiteral($node->right)) {
			$node->left->setAttribute(self::AttributeName, $node);
		} elseif (self::isNullLiteral($node->left)) {
			$node->right->setAttribute(self::AttributeName, $node);
		}

		return null;
	}

	private static function isNullLiteral(Node\Expr $expr): bool
	{
		return $expr instanceof ConstFetch && $expr->name->toLowerString() === 'null';
	}

}
