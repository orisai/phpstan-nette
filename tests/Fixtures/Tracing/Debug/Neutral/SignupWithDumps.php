<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Neutral;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

final class SignupWithDumps extends Control
{

	public function handleSave(bool $withEmail): void
	{
		$form = $this->getComponent('signup');
		dumpTrace($form);
		echo $form['missing']->getValue();
	}

	protected function createComponentSignup(bool $withEmail = false): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		dumpTrace($form);
		if ($withEmail) {
			$form->addEmail('email');
		}

		dumpTrace($form);
		$form->onSuccess[] = static function (Form $form): void {
			$values = $form->getValues();
			echo $values->name . $values->email . $values->nope;
		};
		dumpTrace($form);

		return $form;
	}

}
