<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

class AbsentFactory
{

	public static function create(): Form
	{
		$form = new Form();
		$form->addText('made');

		return $form;
	}

}
