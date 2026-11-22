<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * A button with a validation scope submits only the controls of the scope into getValues(): the others may be missing.
 */
final class MFormValidationScope extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$name = $form->addText('name');
		$form->addText('note');
		$form->addSubmit('save');
		$form->addSubmit('quick')->setValidationScope([$name]);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: string, note: string|null}

		return $form;
	}

}
