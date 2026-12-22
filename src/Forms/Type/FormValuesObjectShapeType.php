<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\Reflection\ClassMemberAccessAnswerer;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Reflection\Type\UnresolvedPropertyPrototypeReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\IsSuperTypeOfResult;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectShapeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function array_filter;
use function array_values;
use function count;
use function in_array;
use function is_int;
use function is_string;
use function ltrim;
use function strlen;
use function substr;

/**
 * The value object getValues() returns, a universal object crate (ArrayHash, stdClass) with typed fields for property
 * and offset access, keeping the crate class identity.
 */
final class FormValuesObjectShapeType extends ObjectShapeType
{

	private string $crateClass;

	/** @var array<string, Type> */
	private array $valueProperties;

	/** @var list<string> */
	private array $optionalKeys;

	private FormShape $shape;

	/**
	 * @param array<string, Type> $properties
	 * @param list<string> $optionalProperties
	 */
	public function __construct(string $crateClass, array $properties, array $optionalProperties, FormShape $shape)
	{
		parent::__construct($properties, $optionalProperties);
		$this->crateClass = $crateClass;
		$this->valueProperties = $properties;
		$this->optionalKeys = $optionalProperties;
		$this->shape = $shape;
	}

	public function getFormShape(): FormShape
	{
		return $this->shape;
	}

	/** @return list<non-empty-string> */
	public function getObjectClassNames(): array
	{
		return $this->crateClass === '' ? [] : [$this->crateClass];
	}

	public function describe(VerbosityLevel $level): string
	{
		// "Nette\Utils\ArrayHash{name: string, …}" instead of ObjectShapeType's "object{…}".
		$shape = parent::describe($level);
		$body = ltrim($this->crateClass, '\\') . substr($shape, strlen('object'));

		if (!$this->shape->getUnknown()->hasUnknown()) {
			return $body;
		}

		// An open shape is unsealed: an unlisted property or offset reads as mixed.
		$separator = $this->valueProperties === [] ? '' : ', ';

		return (string) substr($body, 0, -1) . $separator . '...<mixed>}';
	}

	/**
	 * An object of a class with the same properties is no values crate (a DTO the values are mapped to on another path).
	 */
	public function isSuperTypeOf(Type $type): IsSuperTypeOfResult
	{
		$result = parent::isSuperTypeOf($type);

		return $type->getObjectClassNames() === [] || $type instanceof self
			? $result
			: $result->and($this->crate()->isSuperTypeOf($type));
	}

	public function isOffsetAccessible(): TrinaryLogic
	{
		return TrinaryLogic::createYes();
	}

	/**
	 * Never No: a missing key is the parent's Maybe, as FormShapeUnknownAccessRule alone reports absence.
	 */
	public function hasOffsetValueType(Type $offsetType): TrinaryLogic
	{
		$key = $this->constantKey($offsetType);
		if ($key === null || !isset($this->valueProperties[$key])) {
			return parent::hasOffsetValueType($offsetType);
		}

		return in_array($key, $this->optionalKeys, true)
			? TrinaryLogic::createMaybe()
			: TrinaryLogic::createYes();
	}

	public function getOffsetValueType(Type $offsetType): Type
	{
		$key = $this->constantKey($offsetType);
		if ($key !== null && isset($this->valueProperties[$key])) {
			return $this->valueProperties[$key];
		}

		if ($this->shape->getUnknown()->hasUnknown()) {
			return new MixedType();
		}

		return parent::getOffsetValueType($offsetType);
	}

	public function hasInstanceProperty(string $propertyName): TrinaryLogic
	{
		if (isset($this->valueProperties[$propertyName]) || !$this->shape->getUnknown()->hasUnknown()) {
			return parent::hasInstanceProperty($propertyName);
		}

		// An unlisted field of an open crate is a dynamic property of the real crate.
		return $this->crate()->hasInstanceProperty($propertyName);
	}

	public function getInstanceProperty(
		string $propertyName,
		ClassMemberAccessAnswerer $scope
	): ExtendedPropertyReflection
	{
		if (isset($this->valueProperties[$propertyName]) || !$this->shape->getUnknown()->hasUnknown()) {
			return parent::getInstanceProperty($propertyName, $scope);
		}

		return $this->crate()->getInstanceProperty($propertyName, $scope);
	}

	public function getUnresolvedInstancePropertyPrototype(
		string $propertyName,
		ClassMemberAccessAnswerer $scope
	): UnresolvedPropertyPrototypeReflection
	{
		if (isset($this->valueProperties[$propertyName]) || !$this->shape->getUnknown()->hasUnknown()) {
			return parent::getUnresolvedInstancePropertyPrototype($propertyName, $scope);
		}

		return $this->crate()->getUnresolvedInstancePropertyPrototype($propertyName, $scope);
	}

	public function isIterableAtLeastOnce(): TrinaryLogic
	{
		return $this->crate()->isIterableAtLeastOnce();
	}

	public function isIterable(): TrinaryLogic
	{
		return $this->crate()->isIterable();
	}

	public function getIterableKeyType(): Type
	{
		return $this->crate()->getIterableKeyType();
	}

	public function getIterableValueType(): Type
	{
		return $this->crate()->getIterableValueType();
	}

	/**
	 * Drops the field, keeping the crate class and the open status (unlike ObjectShapeType::unsetOffset()).
	 */
	public function unsetOffset(Type $offsetType): Type
	{
		$key = $this->constantKey($offsetType);
		if ($key === null || !isset($this->valueProperties[$key])) {
			return $this;
		}

		$properties = $this->valueProperties;
		unset($properties[$key]);

		return new self(
			$this->crateClass,
			$properties,
			array_values(array_filter($this->optionalKeys, static fn (string $k): bool => $k !== $key)),
			$this->shape,
		);
	}

	public function hasMethod(string $methodName): TrinaryLogic
	{
		return $this->crate()->hasMethod($methodName);
	}

	public function getMethod(string $methodName, ClassMemberAccessAnswerer $scope): ExtendedMethodReflection
	{
		return $this->crate()->getMethod($methodName, $scope);
	}

	private function crate(): Type
	{
		return new ObjectType($this->crateClass);
	}

	private function constantKey(Type $offsetType): ?string
	{
		$keys = $offsetType->getConstantScalarValues();

		return count($keys) === 1 && (is_int($keys[0]) || is_string($keys[0])) ? (string) $keys[0] : null;
	}

}
