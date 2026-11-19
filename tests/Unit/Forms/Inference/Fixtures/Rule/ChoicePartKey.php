<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class ChoicePartKey
{

	public function radio(string $dynamic): void
	{
		$form = new ApplicationForm();
		$form->addRadioList('size', null, ['s' => 'S', 1 => 'One']);
		$form['size']->getControlPart('s');
		$form['size']->getControlPart('1');
		$form['size']->getControlPart(1);
		$form['size']->getControlPart('xl');
		$form['size']->getLabelPart('xl');
		$form['size']->getControlPart($dynamic);
		$form['size']->getControlPart();
	}

	public function checkboxList(): void
	{
		$form = new ApplicationForm();
		$form->addCheckboxList('tags', null, ['a' => 'A', 'b' => 'B']);
		$form['tags']->getControlPart('a');
		$form['tags']->getLabelPart('c');
	}

	/**
	 * @param array<string, string> $items
	 */
	public function unknownItems(array $items): void
	{
		$form = new ApplicationForm();
		$form->addRadioList('open', null, $items);
		$form['open']->getControlPart('anything');
	}

}
