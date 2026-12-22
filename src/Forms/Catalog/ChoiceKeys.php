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
	 * The keys of an items argument, those inside its groups included.
	 *
	 * @param bool $useKeys false where the values are the keys
	 * @return Type|null null where the type of the items does not tell
	 */
	public static function ofItems(Type $items, bool $useKeys): ?Type
	{
		if (!$items->isArray()->yes()) {
			return null;
		}

		$arrays = $items->getConstantArrays();
		if ($arrays === []) {
			return self::ofItem($items->getIterableKeyType(), $items->getIterableValueType(), $useKeys);
		}

		$keys = [];
		foreach ($arrays as $array) {
			foreach ($array->getKeyTypes() as $i => $key) {
				$known = self::ofItem($key, $array->getValueTypes()[$i], $useKeys);
				if ($known === null) {
					return null;
				}

				$keys[] = $known;
			}
		}

		return $keys === [] ? null : TypeCombinator::union(...$keys);
	}

	private static function ofItem(Type $key, Type $value, bool $useKeys): ?Type
	{
		if ($value->isArray()->yes()) {
			return self::ofItems($value, $useKeys);
		}

		if (!$useKeys) {
			$key = $value->isString()->yes() || $value->isInteger()->yes() ? $value->toArrayKey() : new MixedType();
		} elseif (!$value->isArray()->no()) {
			return null;
		}

		return $key instanceof MixedType || $key instanceof BenevolentUnionType || $key instanceof NeverType
			? null
			: $key;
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
