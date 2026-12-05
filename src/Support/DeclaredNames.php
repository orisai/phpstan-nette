<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;

// The names of declarations in PHPStan's rich parse. An anonymous class is null: PHPStan replaces it by an
// AnonymousClassNode after the NameResolver ran, so its namespacedName stays uninitialized until PHPStan reflects the
// class in the same process.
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
