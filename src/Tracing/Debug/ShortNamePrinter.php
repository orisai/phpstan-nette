<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Debug;

use PhpParser\Node\Name\FullyQualified;
use PhpParser\PrettyPrinter\Standard;

// Code as a dump quotes it: a resolved class or function name by its last part, as it is mostly written.
/**
 * @internal
 */
final class ShortNamePrinter extends Standard
{

	// phpcs:ignore Generic.NamingConventions.CamelCapsFunctionName.ScopeNotCamelCaps
	protected function pName_FullyQualified(FullyQualified $node): string
	{
		return $node->getLast();
	}

}
