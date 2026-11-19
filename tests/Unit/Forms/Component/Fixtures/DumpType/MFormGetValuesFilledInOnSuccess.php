<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use function PHPStan\dumpType;

/**
 * getValues() called inside an onSuccess callback is the filled shape (the form is
 * valid there), so required fields narrow; a bare getValues() outside stays broad.
 */
final class MFormGetValuesFilledInOnSuccess extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addInteger('age');

		$form->onSuccess[] = function (AppForm $form): void {
			dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string, age: int|null}
		};

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{name: string, age: int|string|null}
	}

}
