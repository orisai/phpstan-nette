<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use PhpParser\Node\Arg;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;
use function array_slice;
use function count;
use function is_int;

/**
 * Reads the arguments of a link call, ordered with the destination first.
 */
final class LinkArgumentReader
{

	/**
	 * Component::link() and its relatives take one array of arguments, or every argument after the destination.
	 *
	 * @param list<Arg> $arguments
	 */
	public static function component(array $arguments, Scope $scope): LinkArguments
	{
		$rest = array_slice($arguments, 1);
		foreach ($rest as $argument) {
			if ($argument->unpack) {
				return LinkArguments::open();
			}
		}

		if (count($rest) === 1) {
			$type = $scope->getType($rest[0]->value);
			$array = $type->isArray();
			if ($array->yes()) {
				return self::fromArray($type);
			}

			if ($array->maybe()) {
				return LinkArguments::open();
			}
		}

		$positional = [];
		foreach ($rest as $argument) {
			$positional[] = $scope->getType($argument->value);
		}

		return LinkArguments::known($positional, []);
	}

	/**
	 * @param list<Arg> $arguments
	 */
	public static function generator(array $arguments, Scope $scope): LinkArguments
	{
		if (count($arguments) > 2) {
			return LinkArguments::open();
		}

		if (!isset($arguments[1])) {
			return LinkArguments::known([], []);
		}

		if ($arguments[1]->unpack) {
			return LinkArguments::open();
		}

		$type = $scope->getType($arguments[1]->value);

		return $type->isArray()->yes() ? self::fromArray($type) : LinkArguments::open();
	}

	private static function fromArray(Type $type): LinkArguments
	{
		$arrays = $type->getConstantArrays();
		if (count($arrays) !== 1 || $arrays[0]->getOptionalKeys() !== []) {
			return LinkArguments::open();
		}

		$positional = [];
		$named = [];
		$values = $arrays[0]->getValueTypes();
		foreach ($arrays[0]->getKeyTypes() as $index => $key) {
			$name = $key->getValue();
			if (is_int($name)) {
				$positional[$name] = $values[$index];
			} else {
				$named[$name] = $values[$index];
			}
		}

		return LinkArguments::known($positional, $named);
	}

}
