<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Trace\Support\RuntimeClasses;
use function get_parent_class;
use function is_a;
use function ltrim;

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

		$left = ltrim($a, '\\');
		$right = ltrim($b, '\\');

		if (!RuntimeClasses::isClass($left) || !RuntimeClasses::isClass($right)) {
			return self::NO_COMMON_ANCESTOR;
		}

		// Compiled templates have no namespace, so the name is fully qualified.
		foreach (self::chain($left) as $candidate) {
			if (is_a($right, $candidate, true)) {
				return '\\' . $candidate;
			}
		}

		return self::NO_COMMON_ANCESTOR;
	}

	/**
	 * @return list<string>
	 */
	private static function chain(string $class): array
	{
		$chain = [$class];

		$parent = $class;
		while (($parent = get_parent_class($parent)) !== false) {
			$chain[] = $parent;
		}

		return $chain;
	}

}
