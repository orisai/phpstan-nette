<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds;

final class VendorSheet
{

	/** @var list<mixed> */
	public array $values = [];

	/**
	 * @param mixed $value
	 */
	public function setValue($value): self
	{
		$this->values[] = $value;

		return $this;
	}

	public function each(callable $callback): self
	{
		return $this;
	}

	/**
	 * @template T of self
	 * @param T $sheet
	 * @return T
	 */
	public function merged(self $sheet): self
	{
		return $sheet;
	}

	/**
	 * @return list<array<string, string>>
	 */
	public function rows(): array
	{
		return [['a' => 'b']];
	}

}
