<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class WriteSubclassType
{

	public function text(): void
	{
		$form = new AppForm();
		$form['n'] = new WriteSubclassIntInput();
		$form['n']->setValue(5);
		$form['n']->setValue('x');
		$form['n']->setDefaultValue(null);
		$form->setDefaults(['n' => 5]);
		$form->setDefaults(['n' => 'x']);
	}

	public function choice(): void
	{
		$form = new AppForm();
		$form['s'] = new WriteSubclassIntSelect();
		$form['s']->setItems([1 => 'One', 2 => 'Two']);
		$form['s']->setDefaultValue(1);
		$form['s']->setDefaultValue('zz');
		$form['s']->setDefaultValue(5);
		$form->setDefaults(['s' => 'zz']);

		$form['free'] = new WriteSubclassIntSelect();
		$form['free']->setItems([1 => 'One']);
		$form['free']->checkDefaultValue(false);
		$form['free']->setDefaultValue(5);
	}

}
