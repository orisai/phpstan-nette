<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use function array_keys;

final class OriginalNameCollisionMap
{

	/**
	 * Flips spellings to their lowercase names; a lowercase name with more than one spelling is dropped.
	 *
	 * @param array<string, string> $origToLower spelling => lowercase
	 * @return array<string, string> lowercase => spelling
	 */
	public static function build(array $origToLower): array
	{
		$byLower = [];
		$ambiguous = [];

		foreach ($origToLower as $orig => $lower) {
			if (isset($byLower[$lower]) && $byLower[$lower] !== $orig) {
				$ambiguous[$lower] = true;

				continue;
			}

			$byLower[$lower] = $orig;
		}

		foreach (array_keys($ambiguous) as $lower) {
			unset($byLower[$lower]);
		}

		return $byLower;
	}

}
