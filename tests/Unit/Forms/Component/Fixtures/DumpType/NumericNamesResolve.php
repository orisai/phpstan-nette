<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

final class NumericNamesResolve extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('1');
		$form->addInteger('01');
		$form->addContainer('2')->addCheckbox('3');
		$form->onSuccess[] = static function (AppForm $form, ArrayHash $values): void {
			dumpType($values); // => Nette\Utils\ArrayHash{1: string, 01: int|null, 2: Nette\Utils\ArrayHash{3: bool}}
			dumpType($values->{'1'}); // => string
			dumpType($values['1']); // => string
			dumpType($values[1]); // => string
			dumpType($values->{'2'}->{'3'}); // => bool
		};

		return $form;
	}

	public function go(): void
	{
		$form = $this['form'];
		dumpType($form['1']); // => Nette\Forms\Controls\TextInput
		dumpType($form[1]); // => Nette\Forms\Controls\TextInput
		dumpType($form->getComponent('1')); // => Nette\Forms\Controls\TextInput
		dumpType($form['2'][3]); // => Nette\Forms\Controls\Checkbox
		dumpType($form['2-3']); // => Nette\Forms\Controls\Checkbox
		dumpType($form->getValues('array')); // => array{1: string, '01': int|string|null, 2: array{3: bool}}
		$form['9']->setDisabled(); // !! Form component '9' does not exist.
		$form[9]->setDisabled(); // !! Form component '9' does not exist.
		$form['1']->setDisabled();
	}

	public function invalid(AppForm $form): void
	{
		$form->addText('-1'); // !! Component name '-1' is rejected by Nette at registration: addComponent() accepts a non-empty name of [a-zA-Z0-9_] only, and throws otherwise.
		$form->addText(' 1'); // !! Component name ' 1' is rejected by Nette at registration: addComponent() accepts a non-empty name of [a-zA-Z0-9_] only, and throws otherwise.
		$form->addText('1.5'); // !! Component name '1.5' is rejected by Nette at registration: addComponent() accepts a non-empty name of [a-zA-Z0-9_] only, and throws otherwise.
		$form->addText('1e3');
		dumpType($form['1e3']); // => Nette\Forms\Controls\TextInput
	}

}
