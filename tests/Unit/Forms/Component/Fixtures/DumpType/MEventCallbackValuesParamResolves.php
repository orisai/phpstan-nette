<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Utils\ArrayHash;
use function PHPStan\dumpType;

final class MEventCallbackValuesParamResolves extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addCheckbox('agree');

		$form->onSuccess[] = function (AppForm $form, ArrayHash $values): void {
			dumpType($values->name); // => string
			dumpType($values->agree); // => bool
		};

		$form->onSuccess[] = function (AppForm $form, array $values): void {
			dumpType($values['name']); // => string
			dumpType($values['agree']); // => bool
		};

		return $form;
	}

}
