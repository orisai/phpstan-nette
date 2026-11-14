<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

abstract class AbstractHookBaseControl extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('baseField');
		$this->buildTypeFields($form);
		$this->buildExtraFields($form);

		return $form;
	}

	abstract protected function buildTypeFields(AppForm $form): void;

	protected function buildExtraFields(AppForm $form): void
	{
		$this->buildFooter($form);
	}

	protected function buildFooter(AppForm $form): void
	{
		$form->addText('footer');
	}

	public function readBase(): void
	{
		$this['form']['baseField']->setRequired();
	}

}
