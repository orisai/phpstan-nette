<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

// Before nette/forms 3.3 a second parameter of a button's onClick handler gets the values whatever its type: the builder
// hands it neither the form nor the button.
final class MEventFiredButtonSecond31 extends Control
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
		dumpType($this['clicked']->getValues()); // => Nette\Utils\ArrayHash{base: string}
	}

}
