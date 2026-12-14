<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;

/**
 * The values a builder writes with `$form->setDefaults([…])` or `setValues([…])`, which each named control reads back
 * outside a validated context.
 */
final class WrittenValues
{

	/**
	 * Whether the value reads no local variable, so the scope of the builder's start types it.
	 */
	public static function followed(Expr $value): bool
	{
		return (new NodeFinder())->findFirst(
			$value,
			static fn (Node $node): bool => $node instanceof Variable && $node->name !== 'this',
		) === null;
	}

}
