<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FormRenderer;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class DefaultControl extends Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/DefaultControl.latte');
		$template->render();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
