<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateWrites;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class WritesControl extends Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/WritesControl.latte');
		$template->render();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form['count'] = new IntInput();
		$form->addButton('go');

		return $form;
	}

}
