<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;

// The values a builder writes with `$form->setDefaults([…])` or `setValues([…])`: a text control keeps a written value
// as it is until a submission replaces it, so each control the literal array names reads it back outside a validated
// context.
final class WrittenValues
{

	// A value whose type the scope of the builder's start gives: one reading no local variable.
	public static function followed(Expr $value): bool
	{
		return (new NodeFinder())->findFirst(
			$value,
			static fn (Node $node): bool => $node instanceof Variable && $node->name !== 'this',
		) === null;
	}

}
