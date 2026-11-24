<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds;

final class VendorAction
{

	/** @var list<callable(): void> */
	public array $onClick = [];

	public string $name;

	public function __construct(string $name)
	{
		$this->name = $name;
	}

	/**
	 * @return static
	 */
	public function setIcon(string $icon): self
	{
		return $this;
	}

	/**
	 * @return static
	 */
	public function setTitle(string $title): self
	{
		return $this;
	}

}
