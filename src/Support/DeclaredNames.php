<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;

/**
 * The names of declarations in PHPStan's rich parse; an anonymous class is null, its namespacedName uninitialized until
 * PHPStan reflects the class.
 */
final class DeclaredNames
{

	public static function ofClass(ClassLike $node): ?string
	{
		return isset($node->namespacedName) ? $node->namespacedName->toString() : null;
	}

	public static function ofFunction(Function_ $node): string
	{
		return isset($node->namespacedName) ? $node->namespacedName->toString() : $node->name->toString();
	}

}
