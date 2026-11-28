<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Neutral;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
// no dump function

final class SignupWithoutDumps extends Control
{

	public function handleSave(bool $withEmail): void
	{
		$form = $this->getComponent('signup');
		// no dump
		echo $form['missing']->getValue();
	}

	protected function createComponentSignup(bool $withEmail = false): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		// no dump
		if ($withEmail) {
			$form->addEmail('email');
		}

		// no dump
		$form->onSuccess[] = static function (Form $form): void {
			$values = $form->getValues();
			echo $values->name . $values->email . $values->nope;
		};
		// no dump

		return $form;
	}

}
