<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class MappedTypeOnSomePaths extends Control
{

	public bool $flag = false;

	/** The rows are RowItemBad on some paths only */
	public function rows(): void
	{
		$form = new AppForm();
		$form->addDynamic('rowsGood', function (FormContainer $row): void {
			if ($this->flag) {
				$row->setMappedType(RowItemBad::class);
			}

			$row->addText('label');
		});
		$form->addDynamic('rowsBad', function (FormContainer $row): void {
			$row->addText('label');
		});
		$form->getValues(OuterWithRows::class);
	}

	/** An unvalidated mapping, possible for the class of either path */
	public function unvalidated(): void
	{
		$form = new AppForm();
		if ($this->flag) {
			$form->setMappedType(MappedDtoInt::class);
		} else {
			$form->setMappedType(MappedDtoRequiredInt::class);
		}

		$form->addInteger('n')->setRequired();
		$form->getValues();
	}

	public function reads(): void
	{
		$form = new AppForm();
		$name = $form->addText('name');
		$name->setDisabled();
		if ($this->flag) {
			$form->setMappedType(NameOnlyDto::class);
		}

		$values = $form->getValues();
		$values->name;
	}

	/** Uninitialized in the object, a field with a default is not */
	public function readsOfTwoClasses(): void
	{
		$form = new AppForm();
		$form->addText('name')->setDisabled();
		if ($this->flag) {
			$form->setMappedType(NameOnlyDto::class);
		} else {
			$form->setMappedType(DefaultedNameDto::class);
		}

		$form->getValues()->name;
	}

	/** Unmapped, the field is missing; mapped, its default is read */
	public function readsOfADefault(): void
	{
		$form = new AppForm();
		$form->addText('name')->setDisabled();
		if ($this->flag) {
			$form->setMappedType(DefaultedNameDto::class);
		}

		$form->getValues()->name;
	}

	/** Missing from the object of either class */
	public function readsOfTwoClassesWithoutADefault(): void
	{
		$form = new AppForm();
		$form->addText('name')->setDisabled();
		if ($this->flag) {
			$form->setMappedType(NameOnlyDto::class);
		} else {
			$form->setMappedType(ValueReadsNameDto::class);
		}

		$form->getValues()->name;
	}

	public function aField(): void
	{
		$form = new AppForm();
		$form->addText('name');
		if ($this->flag) {
			$form->setMappedType(NameOnlyDto::class);
		}

		$form->getValues()->name;
	}

}
