<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use PHPStan\TrinaryLogic;
use PHPStan\Type\BenevolentUnionType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function is_scalar;

/**
 * The keys of a choice control by types: those its items have, and whether a value is one of them.
 */
final class ChoiceKeys
{

	private function __construct()
	{
	}

	/**
	 * The keys of an items argument.
	 *
	 * @param bool $useKeys false where the values are the keys
	 * @param bool|null $groups whether an array among the items is a group of items (a select box) or an item (a radio
	 *   or a checkbox list), null where the control is not known
	 * @return Type|null null where the type of the items does not tell
	 */
	public static function ofItems(Type $items, bool $useKeys, ?bool $groups): ?Type
	{
		if (!$items->isArray()->yes()) {
			return null;
		}

		$arrays = $items->getConstantArrays();
		if ($arrays === []) {
			return self::ofItem($items->getIterableKeyType(), $items->getIterableValueType(), $useKeys, $groups);
		}

		$keys = [];
		foreach ($arrays as $array) {
			$items = [];
			foreach ($array->getKeyTypes() as $i => $key) {
				$items[] = [$key, $array->getValueTypes()[$i]];
			}

			$others = $array->getUnsealedTypes();
			if ($others !== null && !$array->isUnsealed()->no()) {
				$items[] = $others;
			}

			foreach ($items as [$key, $value]) {
				$known = self::ofItem($key, $value, $useKeys, $groups);
				if ($known === null) {
					return null;
				}

				$keys[] = $known;
			}
		}

		return $keys === [] ? null : TypeCombinator::union(...$keys);
	}

	private static function ofItem(Type $key, Type $value, bool $useKeys, ?bool $groups): ?Type
	{
		if ($groups !== false || !$useKeys) {
			if ($groups === true && $value->isArray()->yes()) {
				return self::ofItems($value, $useKeys, $groups);
			}

			if (!$value->isArray()->no()) {
				return null;
			}
		}

		if (!$useKeys) {
			$key = self::keyOf($value) ?? new MixedType();
		}

		return $key instanceof MixedType || $key instanceof BenevolentUnionType || $key instanceof NeverType
			? null
			: $key;
	}

	/**
	 * The array key a value becomes; a string that is not known may be a decimal one, which becomes an int.
	 *
	 * @return Type|null null for a value of another type
	 */
	private static function keyOf(Type $value): ?Type
	{
		if ($value->isInteger()->yes()) {
			return $value;
		}

		if (!$value->isString()->yes()) {
			return null;
		}

		return $value->getConstantStrings() === [] && !$value->isNumericString()->no()
			? TypeCombinator::union($value->toArrayKey(), new IntegerType())
			: $value->toArrayKey();
	}

	/**
	 * Whether Nette finds the written value among keys of the type: it compares the value's string form as an array key.
	 */
	public static function isKey(Type $keys, Type $value): TrinaryLogic
	{
		$results = [];
		foreach ($value instanceof UnionType ? $value->getTypes() : [$value] as $part) {
			$results[] = self::isPartKey($keys, $part);
		}

		return TrinaryLogic::extremeIdentity(...$results);
	}

	private static function isPartKey(Type $keys, Type $value): TrinaryLogic
	{
		$constants = $value->getConstantScalarValues();
		if ($constants !== []) {
			$results = [];
			foreach ($constants as $constant) {
				$string = new ConstantStringType(is_scalar($constant) ? (string) $constant : '');
				$results[] = $keys->isSuperTypeOf($string->toArrayKey())->result->or(
					$keys->isSuperTypeOf($string)->result,
				);
			}

			return TrinaryLogic::extremeIdentity(...$results);
		}

		$cases = $value->getEnumCases();
		if ($cases !== []) {
			$results = [];
			foreach ($cases as $case) {
				$backing = $case->getBackingValueType();
				$results[] = $backing === null ? TrinaryLogic::createYes() : self::isPartKey($keys, $backing);
			}

			return TrinaryLogic::extremeIdentity(...$results);
		}

		if (!$value->isInteger()->yes() && !$value->isString()->yes()) {
			return TrinaryLogic::createYes();
		}

		$is = $keys->isSuperTypeOf($value)->result->or($keys->isSuperTypeOf($value->toString())->result);

		// A decimal string is an int key.
		return $is->no() && $value->isString()->yes() && !(new IntegerType())->isSuperTypeOf($keys)->no()
			&& !$value->isNumericString()->no()
			? TrinaryLogic::createMaybe()
			: $is;
	}

	/**
	 * The keys the items have within those the class takes; the latter where no key of the items is.
	 */
	public static function within(Type $items, Type $domain): Type
	{
		$met = TypeCombinator::intersect($items, $domain);

		return $met instanceof NeverType ? $domain : $met;
	}

}
