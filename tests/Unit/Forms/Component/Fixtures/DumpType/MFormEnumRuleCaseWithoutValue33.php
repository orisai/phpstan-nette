<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\EnumRuleCaseWithoutValue;
use function PHPStan\dumpType;

/**
 * A backed enum with a case PHP refuses for its missing value narrows no value of a Form::Enum rule.
 */
final class MFormEnumRuleCaseWithoutValue33 extends BasicFormControl
{

	protected function createComponentEnums(): AppForm
	{
		$form = new AppForm();
		$form->addText('colour')->setRequired()->addRule(Form::Enum, null, EnumRuleCaseWithoutValue::class);

		$form->onSuccess[] = function (AppForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{colour: non-empty-string}
		};

		return $form;
	}

}
