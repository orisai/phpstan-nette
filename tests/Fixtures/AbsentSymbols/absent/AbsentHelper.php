<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

class AbsentHelper
{

	public static function add(Form $form): void
	{
		$form->addText('made');
	}

}
