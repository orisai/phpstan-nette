<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Forms\Form;

// Each call of a helper enters its body again: sixteen calls of sixteen calls of sixteen calls are more bodies than
// one trace enters (Composer::MAX_BODY_ENTRIES).
final class TracedSpending extends Control
{

	protected function createComponentSpending(): Form
	{
		$form = new Form();
		$form->addText('before');
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$this->first($form);
		$form->addText('after');

		return $form;
	}

	private function first(Form $form): void
	{
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
		$this->second($form);
	}

	private function second(Form $form): void
	{
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
		$this->third($form);
	}

	private function third(Form $form): void
	{
		$form->addText('deep');
	}

}
