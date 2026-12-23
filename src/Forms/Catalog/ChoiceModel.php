<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use Nette\Forms\Controls\MultiSelectBox;
use Nette\Forms\Controls\SelectBox;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

final class ChoiceModel
{

	private bool $multi;

	private Type $keyDomain;

	private ?Type $extra;

	public function __construct(bool $multi, Type $keyDomain, ?Type $extra)
	{
		$this->multi = $multi;
		$this->keyDomain = $keyDomain;
		$this->extra = $extra;
	}

	/**
	 * Whether an array among the items of the control is a group of items, as nette/forms' select boxes read it.
	 *
	 * @return bool|null null where the class does not tell
	 */
	public static function groupsItems(string $class): ?bool
	{
		if ($class === '') {
			return null;
		}

		$control = new ObjectType($class);
		$is = (new ObjectType(SelectBox::class))->isSuperTypeOf($control)->result->or(
			(new ObjectType(MultiSelectBox::class))->isSuperTypeOf($control)->result,
		);

		return $is->maybe() ? null : $is->yes();
	}

	public function isMulti(): bool
	{
		return $this->multi;
	}

	public function getKeyDomain(): Type
	{
		return $this->keyDomain;
	}

	/**
	 * The keys, and the free input of an open control.
	 */
	public function getElementType(?Type $keys = null): Type
	{
		$keys ??= $this->keyDomain;

		return $this->extra === null ? $keys : TypeCombinator::union($keys, $this->extra);
	}

	/**
	 * What getValue() reads.
	 *
	 * @param Type|null $keys the keys of the items, null where they are not known
	 */
	public function getReadType(?Type $keys = null): Type
	{
		$element = $this->getElementType($keys);
		if ($this->multi) {
			return TypeCombinator::intersect(new ArrayType(new IntegerType(), $element), new AccessoryArrayListType());
		}

		return $this->extra === null ? TypeCombinator::union($element, new NullType()) : $element;
	}

	public function isOpen(): bool
	{
		return $this->extra !== null;
	}

	public function getExtra(): ?Type
	{
		return $this->extra;
	}

}
