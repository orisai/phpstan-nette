<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use function in_array;

// A submit button's `setValidationScope([...])`: when the button submits, Nette validates the controls of the scope only,
// and getValues() reads only them (`Container::getValues()` takes the submitter's scope). Each control outside the scope
// records the button (ComponentSlot::getScopedOutBy()); which buttons reach a getValues() call is decided where it is
// read (SubmitterContext), from what the button's click handlers do. The replicator's addRemoveOnClick() sets an
// empty scope, and both its addRemoveOnClick() and addCreateOnClick() empty the form's onSuccess in their click handler.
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
