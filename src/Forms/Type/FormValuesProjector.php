<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\ErrorType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use stdClass;

/**
 * The projection of a FormShape into the PHPStan type of its values: getValues() (object crate or array), an on*
 * callback's values parameter and a single field.
 */
final class FormValuesProjector
{

	/**
	 * Whether a class named as getValues()'s $returnType is a universal object crate (ArrayHash, stdClass), which gets
	 * the projected shape, rather than a mapped DTO, which PHPStan types natively.
	 */
	public static function isUniversalCrate(string $className): bool
	{
		return $className === ArrayHash::class || $className === stdClass::class;
	}

	/**
	 * Object view of getValues(): a universal object crate carrying typed fields.
	 *
	 * @param bool $filled narrow required fields to their type after validation (onSuccess, after isValid())
	 */
	public static function projectObject(
		FormShape $shape,
		string $objectClass = ArrayHash::class,
		bool $filled = false
	): Type
	{
		$shape = $shape->withoutOutsideNames();
		$properties = [];
		foreach ($shape->getSlots() as $name => $slot) {
			if ($slot->isOmitted()) {
				continue;
			}

			$value = $filled ? $slot->getFilledValueType() : $slot->getValueType();
			$properties[(string) $name] = self::maybeNullable($value, $slot->valueMaybeAbsent());
		}

		foreach ($shape->getContainers() as $name => $child) {
			$properties[(string) $name] = self::maybeNullable(
				self::containerType($child, true, $filled),
				($shape->getContainerPresence()[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE,
			);
		}

		foreach ($shape->getReplicators() as $name => $replicator) {
			$properties[(string) $name] = self::maybeNullable(
				self::replicatorObjectCollection($replicator, $filled),
				($shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE,
			);
		}

		return new FormValuesObjectShapeType($objectClass, $properties, [], $shape);
	}

	/**
	 * A field that may be absent from the values reads as null, so its value is widened to nullable rather than marked
	 * optional (an optional property resolves to an error on a direct `->field` read).
	 */
	private static function maybeNullable(Type $value, bool $maybe): Type
	{
		return $maybe ? TypeCombinator::union($value, new NullType()) : $value;
	}

	public static function projectArray(FormShape $shape, bool $filled = false): Type
	{
		$shape = $shape->withoutOutsideNames();
		$builder = ConstantArrayTypeBuilder::createEmpty();
		foreach ($shape->getSlots() as $name => $slot) {
			if ($slot->isOmitted()) {
				continue;
			}

			$builder->setOffsetValueType(
				ConstantTypeHelper::getTypeFromValue($name),
				$filled ? $slot->getFilledValueType() : $slot->getValueType(),
				$slot->valueMaybeAbsent(),
			);
		}

		foreach ($shape->getContainers() as $name => $child) {
			$builder->setOffsetValueType(
				ConstantTypeHelper::getTypeFromValue($name),
				self::containerType($child, false, $filled),
				($shape->getContainerPresence()[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE,
			);
		}

		foreach ($shape->getReplicators() as $name => $replicator) {
			$builder->setOffsetValueType(
				ConstantTypeHelper::getTypeFromValue($name),
				new ArrayType(
					new UnionType([new IntegerType(), new StringType()]),
					self::replicatorItemType($replicator, false, $filled),
				),
				($shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE,
			);
		}

		// An open shape may hold more keys: the values array is unsealed.
		if ($shape->getUnknown()->hasUnknown()) {
			$builder->makeUnsealed(new StringType(), new MixedType());
		}

		return $builder->getArray();
	}

	/**
	 * A single field of the values object, projected as projectObject() does.
	 */
	public static function member(FormShape $shape, string $name, bool $filled = false, bool $validated = false): Type
	{
		$slots = $shape->getSlots();
		if (isset($slots[$name]) && !$slots[$name]->isOmitted()) {
			$slot = $slots[$name];
			if ($slot->isTypeOpaque()) {
				return new MixedType();
			}

			if ($filled) {
				$value = $slot->getFilledValueType();
			} elseif ($validated) {
				$value = $slot->getValidatedValueType();
			} else {
				$value = $slot->getValueType();
			}

			return $slot->valueMaybeAbsent()
				? TypeCombinator::union($value, new NullType())
				: $value;
		}

		$containers = $shape->getContainers();
		if (isset($containers[$name])) {
			$child = self::containerType($containers[$name], true, $filled);

			return ($shape->getContainerPresence()[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE
				? TypeCombinator::union($child, new NullType())
				: $child;
		}

		$replicators = $shape->getReplicators();
		if (isset($replicators[$name])) {
			return self::replicatorObjectCollection($replicators[$name], $filled);
		}

		return $shape->getUnknown()->hasUnknown() ? new MixedType() : new ErrorType();
	}

	/**
	 * A nested container's or row's value under a crate parent: the class its own setMappedType() sets, otherwise the
	 * crate or array shape of its fields.
	 */
	private static function containerType(FormShape $child, bool $asObject, bool $filled): Type
	{
		return self::mapped(
			$child,
			static fn (string $class): Type => new ObjectType($class),
			static fn (): Type => $asObject
				? self::projectObject($child, ArrayHash::class, $filled)
				: self::projectArray($child, $filled),
		);
	}

	/**
	 * The values of a container on every path: of each class setMappedType() may have set, the unmapped ones where a path
	 * sets none.
	 *
	 * @param callable(string): Type $class
	 * @param callable(): Type $unmapped
	 */
	public static function mapped(FormShape $shape, callable $class, callable $unmapped): Type
	{
		$types = [];
		foreach ($shape->getMappedTypes() as $mapped) {
			$types[] = $mapped === null ? $unmapped() : $class($mapped);
		}

		return TypeCombinator::union(...$types);
	}

	/**
	 * The rows of a replicator in the object view: an ArrayHash, unlike the array view's `array<int|string, …>`.
	 */
	private static function replicatorObjectCollection(ReplicatorShape $replicator, bool $filled): Type
	{
		return new GenericObjectType(ArrayHash::class, [self::replicatorItemType($replicator, true, $filled)]);
	}

	private static function replicatorItemType(ReplicatorShape $replicator, bool $asObject, bool $filled): Type
	{
		return self::containerType($replicator->getInner(), $asObject, $filled);
	}

}
