<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds;

use Nette\Forms\Controls\BaseControl;

class VendorPicker extends BaseControl
{

	/** @var list<mixed> */
	public array $items = [];

	/**
	 * @param object|array<mixed> $items
	 * @return static
	 */
	public function pickItems($items): self
	{
		$this->items[] = $items;

		return $this;
	}

	/**
	 * @param array<mixed> $items
	 * @return static
	 */
	public function pickList(array $items): self
	{
		$this->items[] = $items;

		return $this;
	}

}
