<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class WriteFixedValue
{

	public function accepted(): void
	{
		$form = new ApplicationForm();
		$form->addText('a')->setFixedValue('x');
		$form->addSelect('b', null, [1 => 'One'])->setFixedValue(1);
	}

	public function rejected(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form['a']->setFixedValue([1, 2]);
		$form->addSelect('b', null, [1 => 'One']);
		$form['b']->setFixedValue(1.5);
		$form->addUpload('c');
		$form['c']->setFixedValue(null);
		$form->addText('d')->setFixedValue(5);
	}

}
