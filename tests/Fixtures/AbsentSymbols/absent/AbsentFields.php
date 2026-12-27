<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

trait AbsentFields
{

	private function addFields(Form $form): void
	{
		$form->addText('made');
	}

}
