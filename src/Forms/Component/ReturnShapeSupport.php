<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use function ltrim;
use function strpos;

final class ReturnShapeSupport
{

	// A shape names a class a type carrier may wrap: not unknown, not `mixed` and not a join of classes.

	/**
	 * @phpstan-assert-if-false !null $className
	 */
	public static function isClassNameUnresolved(?string $className): bool
	{
		return $className === null
			|| ltrim($className, '\\') === 'mixed'
			|| strpos($className, '|') !== false;
	}

}
