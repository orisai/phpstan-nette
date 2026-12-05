<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * nette/forms 3.3.2: setFixedValue() is setDisabled()->setOmitted(false)->setValue(), so the control stays among the
 * values, even after setOmitted(), and returns itself.
 */
final class MFormFixedValue332 extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('plain');
		$form->addText('fixed')->setFixedValue('x');
		$form->addText('omitted')->setOmitted()->setFixedValue('x');
		$form->addText('omittedAfter')->setFixedValue('x')->setOmitted();
		$form->addText('disabled')->setDisabled();
		$form->addInteger('number')->setFixedValue(5)->setRequired();

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{plain: string, fixed: string, omitted: string, number: int|string|null}
		dumpType($form['number']); // => Nette\Forms\Controls\TextInput

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{plain: string, fixed: string, omitted: string, number: int}
		};

		return $form;
	}

}
