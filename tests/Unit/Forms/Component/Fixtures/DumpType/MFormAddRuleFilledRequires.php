<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * Rules::addRule() stores Form::Filled (Form::Required is the same rule) as the control's required rule, exactly as
 * setRequired() does; inside a condition it belongs to the condition's rules and does not make the control required.
 */
final class MFormAddRuleFilledRequires extends BaseFormControl
{

	protected function createComponentRuled(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('filled')->addRule(Form::Filled);
		$form->addText('required')->addRule(Form::Required, 'Fill it');
		$form->addText('literal')->addRule(':filled');
		$form->addText('plain');
		$form->addText('cond')->addCondition(Form::Equal, 'x')->addRule(Form::Filled);
		$separate = $form->addText('separate');
		$separate->addRule(Form::Filled);

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{filled: non-empty-string, required: non-empty-string, literal: non-empty-string, plain: string, cond: string, separate: non-empty-string}
		};

		return $form;
	}

}
