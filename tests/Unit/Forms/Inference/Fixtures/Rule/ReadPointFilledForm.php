<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form;

// One trait method, two using classes: in one the call between the add and the read takes the form by reference, in
// the other by value.
trait ReadPointFilledForm
{

	public bool $flag = false;

	protected function createComponentFilled(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('t');
			$this->fill($form);
			$form['t']->getValue();
		}

		return $form;
	}

}
