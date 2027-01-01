<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class PartsControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	public function render(): void
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$box->addInteger('number');
		$built = $this['form']['inner'];

		$template = $this->getTemplate();
		$template->form = $form;
		$template->box = $box;
		$template->built = $built;
		$template->render(__DIR__ . '/PartsControl.latte');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('inner')->addText('text');

		return $form;
	}

}
