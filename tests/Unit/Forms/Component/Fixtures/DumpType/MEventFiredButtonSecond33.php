<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

// nette/forms 3.3 resolves the first two parameters of a button's onClick handler by their types: the builder fires the
// handler with the button's form at a second parameter typed as the form, and the button at one typed as the button.
final class MEventFiredButtonSecond33 extends Control
{

	protected function createComponentClicked(): Form
	{
		$form = new Form();
		$form->addText('base');
		$send = $form->addSubmit('send');
		$send->onClick[] = [$this, 'clickedWithForm'];
		$send->onClick[] = static function (SubmitButton $button, SubmitButton $again): void {
			$again->getForm()->addText('again');
		};

		return $form;
	}

	public function clickedWithForm(SubmitButton $button, Form $form): void
	{
		$form->addText('second');
	}

	public function render(): void
	{
		dumpType($this['clicked']->getValues()); // => Nette\Utils\ArrayHash{base: string, second: string|null, again: string|null}
	}

}
