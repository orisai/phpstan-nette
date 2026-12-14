<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

/**
 * A button's onClick handler gets the form at a parameter typed as the form, the button at an untyped one.
 */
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
