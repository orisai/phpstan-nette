<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

function absent_fields(Form $form): void
{
	$form->addText('made');
}
