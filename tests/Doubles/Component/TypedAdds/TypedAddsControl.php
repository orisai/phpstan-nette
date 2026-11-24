<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;
use function is_string;

final class TypedAddsControl extends Control
{

	private VendorSheet $sheet;

	public function __construct(VendorSheet $sheet)
	{
		$this->sheet = $sheet;
	}

	public function handChild(string $dynamic): void
	{
		$this->sheet->setValue($this->getComponent($dynamic));
	}

	public function handNarrowed(): void
	{
		$value = $this->getParameter('value');
		if (is_string($value)) {
			$this->sheet->setValue($value);
		}
	}

	/**
	 * @param mixed $id
	 */
	public function handleRemove($id): void
	{
		$this->sheet->setValue($id);
	}

	/**
	 * @param mixed $parent
	 */
	public function attachTo($parent): void
	{
		$parent['outside'] = new Control();
	}

	public function addThroughUntyped(): void
	{
		$this->find()->addComponent(new Control(), 'outside');
		$this->find()->register($this->getPresenter());
	}

	/**
	 * @return mixed
	 */
	private function find()
	{
		return $this->getParent();
	}

}
