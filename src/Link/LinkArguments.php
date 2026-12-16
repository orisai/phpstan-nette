<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use PHPStan\Type\Type;

/**
 * The arguments a link passes, as nette/application receives them: positional by index, named by key.
 */
final class LinkArguments
{

	/** @var array<int, Type> */
	private array $positional;

	/** @var array<string, Type> */
	private array $named;

	private bool $open;

	/**
	 * @param array<int, Type> $positional
	 * @param array<string, Type> $named
	 */
	private function __construct(array $positional, array $named, bool $open)
	{
		$this->positional = $positional;
		$this->named = $named;
		$this->open = $open;
	}

	/**
	 * @param array<int, Type> $positional
	 * @param array<string, Type> $named
	 */
	public static function known(array $positional, array $named): self
	{
		return new self($positional, $named, false);
	}

	/**
	 * Arguments whose keys are not known: an unpacked array, an array of an unknown shape.
	 */
	public static function open(): self
	{
		return new self([], [], true);
	}

	public function isOpen(): bool
	{
		return $this->open;
	}

	/**
	 * @return array<int, Type>
	 */
	public function getPositional(): array
	{
		return $this->positional;
	}

	/**
	 * @return array<string, Type>
	 */
	public function getNamed(): array
	{
		return $this->named;
	}

}
