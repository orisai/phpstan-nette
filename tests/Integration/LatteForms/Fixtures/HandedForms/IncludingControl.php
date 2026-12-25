<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class IncludingControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->form = $this['edit'];
		$template->render(__DIR__ . '/IncludingControl.latte');
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	protected function createComponentGrid(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
