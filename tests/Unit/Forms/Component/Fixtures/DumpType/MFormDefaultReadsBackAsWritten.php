<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * A text control keeps a written default as it is until a submission replaces it.
 */
final class MFormDefaultReadsBackAsWritten extends BasicFormControl
{

	protected function createComponentDefaults(): AppForm
	{
		$form = new AppForm();
		$form->addText('count')->setDefaultValue(5);
		$hidden = $form->addHidden('id');
		$hidden->setValue(3);
		$form->addInteger('age')->setDefaultValue('7');
		$form->addText('name')->setDefaultValue('x');

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{count: 5|string, id: 3|string|null, age: int|string|null, name: string}

		$form->onSuccess[] = function (AppForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{count: string, id: string|null, age: int|null, name: string}
		};

		return $form;
	}

}
