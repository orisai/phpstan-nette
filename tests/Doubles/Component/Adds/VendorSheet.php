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

	/**
	 * @return list<array<string, string>>
	 */
	public function rows(): array
	{
		return [['a' => 'b']];
	}

}
