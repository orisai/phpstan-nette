<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Nette\Support\ReflectedClasses;

/**
 * The deepest common class ancestor two disagreeing renderer types widen to; `mixed` for types sharing only an
 * interface or not bare class names.
 */
final class CommonClassAncestor
{

	public const NO_COMMON_ANCESTOR = 'mixed';

	private function __construct()
	{
	}

	public static function of(string $a, string $b): string
	{
		if ($a === $b) {
			return $a;
		}

		$left = ReflectedClasses::find($a);
		if ($left === null || !ReflectedClasses::isClass($a) || !ReflectedClasses::isClass($b)) {
			return self::NO_COMMON_ANCESTOR;
		}

		// Compiled templates have no namespace, so the name is fully qualified.
		foreach ([$left->getName(), ...$left->getParentClassesNames()] as $candidate) {
			if (ReflectedClasses::isA($b, $candidate)) {
				return '\\' . $candidate;
			}
		}

		return self::NO_COMMON_ANCESTOR;
	}

}
