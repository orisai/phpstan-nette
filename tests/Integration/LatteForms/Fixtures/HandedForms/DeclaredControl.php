<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class DeclaredControl extends Control
{

	public string $view = 'head';

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->form = $this['edit'];
		if ($this->view === 'head') {
			$template->setFile(__DIR__ . '/DeclaredHead.latte');
		} elseif ($this->view === 'nullable') {
			$template->setFile(__DIR__ . '/DeclaredNullable.latte');
		} elseif ($this->view === 'parameters') {
			$template->setFile(__DIR__ . '/DeclaredParameters.latte');
		} else {
			$template->setFile(__DIR__ . '/DeclaredOther.latte');
		}

		$template->render();
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
