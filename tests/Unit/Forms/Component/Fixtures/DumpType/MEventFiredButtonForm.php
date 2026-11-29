<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

// Form::invokeHandlers() gives a button's onClick handler the form at a parameter the form is an instance of, before the
// button: the builder fires the handler with the button's form there, the button where the parameter is untyped or of
// a class only the button is, and neither where it takes the values.
final class MEventFiredButtonForm extends Control
{

	protected function createComponentClicked(): Form
	{
		$form = new Form();
		$form->addText('base');
		$send = $form->addSubmit('send');
		$send->onClick[] = static function (Form $form): void {
			$form->addText('closure');
		};
		$send->onClick[] = [$this, 'clicked'];
		$send->onClick[] = static function (IComponent $form): void {
			$form->addText('component');
		};
		$send->onClick[] = static function ($button): void {
			$button->getForm()->addText('untyped');
		};
		$send->onClick[] = static function (SubmitButton $button): void {
			$button->getForm()->addText('button');
		};
		$send->onClick[] = static function (array $values): void {
			$values['valuesOnly'] = 1;
		};

		return $form;
	}

	public function clicked(Form $form): void
	{
		$form->addText('method');
	}

	public function render(): void
	{
		dumpType($this['clicked']->getValues()); // => Nette\Utils\ArrayHash{base: string, closure: string|null, method: string|null, component: string|null, untyped: string|null, button: string|null}
	}

}
