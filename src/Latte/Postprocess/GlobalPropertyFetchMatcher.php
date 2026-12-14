<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Node;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;

/**
 * Matches a `$this->global->property` read of a runtime-provided global (uiControl, uiPresenter, snippetDriver,
 * formsStack).
 */
final class GlobalPropertyFetchMatcher
{

	private function __construct()
	{
	}

	public static function matches(Node $node, string $property): bool
	{
		if (
			!$node instanceof PropertyFetch
			|| !$node->name instanceof Identifier
			|| $node->name->toString() !== $property
		) {
			return false;
		}

		$global = $node->var;

		return $global instanceof PropertyFetch
			&& $global->name instanceof Identifier
			&& $global->name->toString() === 'global'
			&& $global->var instanceof Variable
			&& $global->var->name === 'this';
	}

}
