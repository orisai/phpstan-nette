<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;

final class UnprotectedControl extends Control
{

	protected function createComponentForm(): ProtectedForm
	{
		$form = new ProtectedForm();
		unset($form['_token_']);
		$form->addText('note');

		return $form;
	}

	protected function createComponentInput(): ProtectedForm
	{
		return new ProtectedForm();
	}

	public function reload(): void
	{
		unset($this['input']['_token_']);
	}

}
