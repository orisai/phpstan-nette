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
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/GetValuesInvalidForm.php'],
			[
				[
					'getValues() always throws Nette\InvalidStateException here.',
					16,
					'Nette runs this callback while it validates the form, when getValues() is not allowed. ' . $advice,
				],
				[
					'getValues() always warns here: the form is not valid.',
					22,
					'Nette calls an onError handler for an invalid form, and getValues() then triggers a warning and returns the values the rules did not convert. ' . $advice,
				],
				[
					'getValues() may warn here: the form may not be valid.',
					26,
					'Where an onValidate handler runs for a form whose controls failed their rules too, getValues() triggers a warning and returns the values the rules did not convert. ' . $advice,
				],
				[
					'getValues() always warns here: the form is not valid.',
					40,
					'Nette calls an onError handler for an invalid form, and getValues() then triggers a warning and returns the values the rules did not convert. ' . $advice,
				],
				[
					'getValues() may warn here: the form may not be valid.',
					45,
					'Where the handler runs for an invalid form on some paths, getValues() triggers a warning and returns the values the rules did not convert. ' . $advice,
				],
			],
		);
	}

}
