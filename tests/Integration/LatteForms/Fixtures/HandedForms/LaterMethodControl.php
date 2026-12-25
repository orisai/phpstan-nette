<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class LaterMethodControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$this->prepare();
		$this->getTemplate()->form->addText('second');
		$this->getTemplate()->render(__DIR__ . '/LaterMethodControl.latte');
	}

	private function prepare(): void
	{
		$form = new Form();
		$form->addText('name');
		$this->getTemplate()->form = $form;
	}

}
