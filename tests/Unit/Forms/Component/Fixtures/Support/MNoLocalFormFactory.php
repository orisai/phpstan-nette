<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support;

use Nette\Application\UI\Form;

final class MNoLocalFormFactory
{

	public function createForm(): Form
	{
		$form = new Form();
		$form->addProtection('expired');
		$form->addText('note');

		return $form;
	}

}
