<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor;

use Nette\Forms\Controls\SelectBox;

class TracedVendorColumn
{

	private TracedVendorGrid $grid;

	private string $name;

	/** @var callable|null */
	private $render = null;

	/** @var callable|null */
	private $editable = null;

	public function __construct(TracedVendorGrid $grid, string $name)
	{
		$this->grid = $grid;
		$this->name = $name;
	}

	public function setCustomRender(callable $render): self
	{
		$this->render = $render;

		return $this;
	}

	public function setEditableCallback(callable $editable): self
	{
		$this->editable = $editable;

		return $this;
	}

	public function isEditable(): bool
	{
		return $this->editable !== null;
	}

	/**
	 * @param array<int|string, string> $items
	 */
	public function setFilterSelect(array $items): self
	{
		$filters = $this->grid->filters();
		$filters->removeComponent($filters[$this->name]);
		$select = new SelectBox(null, $items);
		$filters->addComponent($select, $this->name);
		foreach ($items as $value => $_) {
			if ($value === '') {
				$select->setPrompt('-');
			}
		}

		return $this;
	}

}
