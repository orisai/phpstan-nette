<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class BranchControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	private bool $second = false;

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->form = $this['first'];
		if ($this->second) {
			$template->form = $this['second'];
			$template->sometimes = $this['second'];
		}

		$template->render(__DIR__ . '/BranchControl.latte');
	}

	public function useSecond(): void
	{
		$this->second = true;
	}

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->addText('first');

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
