<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

trait AbsentBuilds
{

	public static function build(Form $form): void
	{
		$form->addText('made');
	}

}
