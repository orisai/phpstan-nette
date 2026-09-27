<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Utils\ArrayHash;
use function PHPStan\dumpType;

final class MEventCallbackFirstParamValuesResolves extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name');

		$form->onSuccess[] = function (ArrayHash $values): void {
			dumpType($values->name); // => string
		};

		$form->onSuccess[] = function (array $values): void {
			dumpType($values['name']); // => string
		};

		return $form;
	}

}
