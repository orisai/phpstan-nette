<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Stringable;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class WriteChoiceScalar
{

	public function write(): void
	{
		$form = new ApplicationForm();
		$form->addSelect('a', null, [1 => 'One', 'b' => 'Bee']);
		$form['a']->setValue(1.0);
		$form['a']->setValue(true);
		$form['a']->setValue(1.5);
		$form['a']->setValue(false);
		$form['a']->setValue(new WriteChoiceKey());
		$form['a']->setValue([1]);
		$form->addRadioList('r', null, [1 => 'One']);
		$form['r']->setValue(1.0);
	}

}

final class WriteChoiceKey implements Stringable
{

	public function __toString(): string
	{
		return 'b';
	}

}
