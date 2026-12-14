<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/** Which rules make a control required on the installed nette/forms, as the Forms analysis narrows its value. */
final class FormRulesParityTest extends BaseTestCase
{

	public function testAddRuleFilledRequiresTheControlOutsideACondition(): void
	{
		$form = new Form();
		$filled = $form->addText('filled')->addRule(Form::Filled);
		$required = $form->addText('required')->addRule(Form::Required, 'Fill it');
		$literal = $form->addText('literal')->addRule(':filled');
		$conditional = $form->addText('cond');
		$conditional->addCondition(Form::Equal, 'x')->addRule(Form::Filled);

		self::assertSame(
			[true, true, true, false],
			[$filled->isRequired(), $required->isRequired(), $literal->isRequired(), $conditional->isRequired()],
		);
	}

}
