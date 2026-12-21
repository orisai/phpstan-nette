<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Controls\Button;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class WriteButtons
{

	public function writes(bool $flag): void
	{
		$form = new AppForm();
		$form->addButton('b');
		$form->addSubmit('s');
		$form->addImageButton('i');
		$form['own'] = new Button();
		$form['b']->setValue('x');
		$form['b']->setValue(null);
		$form['b']->setValue(5);
		$form['b']->setDefaultValue(true);
		$form['b']->setValue($flag ? 5 : 'x');
		$form['own']->setValue(1.5);
		$form['s']->setValue(5);
		$form['i']->setValue([1, 2]);
		$form->setDefaults(['b' => 5]);
		$form->setDefaults(['b' => 'Go', 's' => 1, 'i' => [1, 2]]);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function wholeRow(array $row): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addButton('b');
		$form->setDefaults($row);
	}

}
