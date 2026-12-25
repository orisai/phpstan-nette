<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class UnknownWriteControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public string $variable = 'x';

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->form = $this['edit'];
		$template->{$this->variable} = 1;
		$template->render(__DIR__ . '/UnknownWriteControl.latte');
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
