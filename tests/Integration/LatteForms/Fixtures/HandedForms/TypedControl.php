<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class TypedControl extends Control
{

	public function render(): void
	{
		$template = $this->createTemplate(TypedTemplate::class);
		$template->form = $this['edit'];
		$template->render(__DIR__ . '/TypedControl.latte');
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
