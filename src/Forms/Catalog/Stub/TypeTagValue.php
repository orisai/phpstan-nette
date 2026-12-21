<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;

/**
 * A type a class tag declares, with the bound a subclass may specialise it within.
 */
final class TypeTagValue implements TagValue
{

	private string $raw;

	private Type $type;

	private ?Type $bound;

	public function __construct(string $raw, Type $type, ?Type $bound)
	{
		$this->raw = $raw;
		$this->type = $type;
		$this->bound = $bound;
	}

	/**
	 * @return string the type as written
	 */
	public function getRaw(): string
	{
		return $this->raw;
	}

	public function getType(): Type
	{
		return $this->type;
	}

	/**
	 * @return Type|null null without `of`
	 */
	public function getBound(): ?Type
	{
		return $this->bound;
	}

	public function equals(TagValue $other): bool
	{
		return $other instanceof self && $other->describe() === $this->describe();
	}

	public function describe(): string
	{
		return $this->type->describe(VerbosityLevel::precise())
			. ($this->bound === null ? '' : ' of ' . $this->bound->describe(VerbosityLevel::precise()));
	}

}
