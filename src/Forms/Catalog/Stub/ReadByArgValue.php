<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function implode;
use function ksort;

/**
 * The read types a method leaves by its argument, `*` for any other.
 */
final class ReadByArgValue implements TagValue
{

	/** @var array<string, Type> */
	private array $types;

	/**
	 * @param array<string, Type> $types
	 */
	public function __construct(array $types)
	{
		ksort($types);
		$this->types = $types;
	}

	/**
	 * @return array<string, Type>
	 */
	public function getTypes(): array
	{
		return $this->types;
	}

	public function equals(TagValue $other): bool
	{
		return $other instanceof self && $other->describe() === $this->describe();
	}

	public function describe(): string
	{
		$entries = [];
		foreach ($this->types as $argument => $type) {
			$entries[] = $argument . '=' . $type->describe(VerbosityLevel::precise());
		}

		return implode('; ', $entries);
	}

}
