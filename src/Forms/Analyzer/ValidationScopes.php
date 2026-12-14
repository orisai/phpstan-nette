<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use function in_array;

/**
 * Applies a submit button's `setValidationScope([...])`: every control outside the scope records the button.
 */
final class ValidationScopes
{

	/**
	 * @param list<string> $names
	 */
	public static function outside(FormShape $shape, array $names, ScopedSubmitter $submitter): FormShape
	{
		$slots = $shape->getSlots();
		foreach ($slots as $name => $slot) {
			if (!in_array((string) $name, $names, true)) {
				$slots[$name] = $slot->withScopedOutBy($submitter);
			}
		}

		$containers = $shape->getContainers();
		foreach ($containers as $name => $child) {
			if (!in_array((string) $name, $names, true)) {
				$containers[$name] = self::outside($child, [], $submitter);
			}
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

}
