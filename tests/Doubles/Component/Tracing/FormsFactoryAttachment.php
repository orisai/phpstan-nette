<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class FormsFactoryAttachment
{

	public function aFactoryAttachesWhatItCreates(): void
	{
		$form = new Form();
		$form->addText('name')->getForm();
		$form->addContainer('box')->getForm();
	}

	public function addComponentOfFormsAttachesItsArgument(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'name');
		$input->getForm();
	}

	public function aControlNothingAddsIsDetached(): void
	{
		$input = new TextInput();
		$input->getForm();
	}

}
