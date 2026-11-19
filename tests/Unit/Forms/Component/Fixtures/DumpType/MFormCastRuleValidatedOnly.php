<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * A cast rule converts the value only when the form validates: an unsubmitted form, an invalid one (onError) and the
 * untrusted values keep the submitted string.
 */
final class MFormCastRuleValidatedOnly extends BaseFormControl
{

	protected function createComponentCasts(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('ruled')->addRule(Form::Integer);
		$form->addText('ruledFloat')->addRule(Form::Float);
		$form->addText('ruledNullable')->setNullable()->addRule(Form::Integer);
		$form->addInteger('native');
		$form->addFloat('nativeFloat');

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{ruled: int|string, ruledFloat: float|string, ruledNullable: int|string|null, native: int|string|null, nativeFloat: float|string|null}

		$form->onError[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{ruled: int|string, ruledFloat: float|string, ruledNullable: int|string|null, native: int|string|null, nativeFloat: float|string|null}
		};

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{ruled: ''|int, ruledFloat: ''|float, ruledNullable: int|null, native: int|null, nativeFloat: float|null}
		};

		return $form;
	}

}
