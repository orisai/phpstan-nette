<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use function ltrim;
use function strpos;

final class ReturnShapeSupport
{

	/**
	 * Whether the class name is none a type carrier may wrap: unknown, `mixed` or a join of classes.
	 *
	 * @phpstan-assert-if-false !null $className
	 */
	public static function isClassNameUnresolved(?string $className): bool
	{
		return $className === null
			|| ltrim($className, '\\') === 'mixed'
			|| strpos($className, '|') !== false;
	}

}
