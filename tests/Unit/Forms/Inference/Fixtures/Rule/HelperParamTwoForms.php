<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

// A private method handed two closed forms by the builders' calls on `$this`: a name only one of them holds is
// possible, one neither holds and the method does not add does not exist, and what the method itself, or a private
// method it calls, adds before a read exists. A name the builder adds only once the call returned is not there yet at
// runtime; the answer, the form at the call with what may be added until the calling method ends, takes it as
// possible, and a name the builder removes once the call returned is still there.
final class HelperParamTwoForms extends Control
{

	private bool $flag = false;

	protected function createComponentFirst(): AppForm
	{
		$form = new AppForm();
		$form->addText('first');
		$form->addText('shared');
		$this->fillBoth($form);
		$form->addText('later');
		unset($form['shared']);

		return $form;
	}

	protected function createComponentSecond(): AppForm
	{
		$form = new AppForm();
		$form->addText('second');
		$form->addText('shared');
		$this->fillBoth($form);

		return $form;
	}

	private function fillBoth(AppForm $form): void
	{
		$form['shared']->getValue();
		if ($this->flag) {
			$form['first']->getValue();
		}

		$form->addText('own');
		$form['own']->getValue();
		$this->more($form);
		$form['more']->getValue();
		if ($this->flag) {
			$form['later']->getValue();
			$form['nope']->getValue();
		}
	}

	private function more(AppForm $form): void
	{
		$form->addText('more');
	}

}
