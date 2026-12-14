<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use function in_array;
use function strncmp;

/**
 * The add* names that register a component, as against the vendor add* names attaching a validation rule, an error or a
 * rendering group; an add* name this has never seen counts as registering.
 */
final class RegisteringMethodName
{

	private const NON_REGISTERING_ADD_METHODS = [
		'addError',
		'addRule',
		'addCondition',
		'addConditionOn',
		'addFilter',
		'addGroup',
	];

	private function __construct()
	{
	}

	public static function matches(string $name): bool
	{
		if ($name === 'offsetSet') {
			return true;
		}

		return strncmp($name, 'add', 3) === 0 && !in_array($name, self::NON_REGISTERING_ADD_METHODS, true);
	}

}
