<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class PassedControl extends Control
{

	private bool $on = false;

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$this['form']['first']->getName();
		$this['form']['first']->getName();
		$this->getTemplate()->render(__DIR__ . '/PassedControl.latte');
	}

	public function turnOn(): void
	{
		$this->on = true;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		if ($this->on) {
			$form->addText('first');
			$form->addText('second');
		}

		return $form;
	}

}
