<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Form;

final class FormFactory
{

	public function create(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
