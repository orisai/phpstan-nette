<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\GetValuesOnInvalidFormRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<GetValuesOnInvalidFormRule>
 */
final class InferenceGetValuesInvalidFormRuleTest extends InferenceRuleTest
{

	/** @return GetValuesOnInvalidFormRule */
	protected function getRule(): Rule
	{
		return new GetValuesOnInvalidFormRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	public function testGetValuesWhereTheFormIsNotValidIsReported(): void
	{
		$advice = 'Use getUntrustedValues(), which reads the values as they are.';
		$decides = 'A condition on $form->isValid() or $form->hasErrors() decides it. ';
		$throws = 'Nette runs this callback while it validates the form, when getValues() is not allowed. ' . $advice;
		$onError = 'Nette calls an onError handler for an invalid form, and getValues() then triggers a warning and returns the values the rules did not convert. ' . $advice;
		$onValidate = 'Where an onValidate handler runs for a form whose controls failed their rules, getValues() triggers a warning and returns the values the rules did not convert. ' . $decides . $advice;
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/GetValuesInvalidForm.php'],
			[
				['getValues() always throws Nette\InvalidStateException here.', 17, $throws],
				['getValues() always throws Nette\InvalidStateException here.', 20, $throws],
				['getValues() always warns here: the form is not valid.', 26, $onError],
				['getValues() may warn here: the form may not be valid.', 33, $onValidate],
				[
					'getValues() always warns here: the form is not valid.',
					39,
					'The condition proves the form has errors, and getValues() triggers a warning and returns the values the rules did not convert. ' . $advice,
				],
				['getValues() may warn here: the form may not be valid.', 46, $onValidate],
				['getValues() always warns here: the form is not valid.', 67, $onError],
				[
					'getValues() may warn here: the form may not be valid.',
					72,
					'The method is also an onError handler (registered in Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\GetValuesInvalidForm::createComponentForm()); there, getValues() triggers a warning and returns the values the rules did not convert. ' . $decides . $advice,
				],
				['getValues() always throws Nette\InvalidStateException here.', 84, $throws],
			],
		);
	}

}
