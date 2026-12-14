<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/** On nette/forms 3.3 a second parameter typed as the form gets the form, the first the values. */
final class HandlerSenderFormSecond33 extends Control
{

	protected function createComponentSearchForm(): Form
	{
		$form = new Form();
		$form->addText('q');
		$form->onSuccess[] = [$this, 'swappedSucceeded'];

		return $form;
	}

	public function swappedSucceeded(array $values, Form $form): void
	{
		dumpType($values['q']); // => mixed
		dumpType($form['q']); // => Nette\Forms\Controls\TextInput
	}

}
