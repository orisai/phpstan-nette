<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\FormExistenceCheckConstantRule;
use PHPStan\Rules\Rule;
use PHPStan\Rules\Variables\IssetRule;
use PHPStan\Rules\Variables\NullCoalesceRule;
use PHPStan\Testing\CompositeRule;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

/**
 * PHPStan's rules of a constant isset() and ?? beside the forms' one: a check the forms' rule decides is reported once.
 *
 * @extends InferenceRuleTest<CompositeRule>
 */
final class InferenceDecidedExistenceCheckRuleTest extends InferenceRuleTest
{

	/** @return CompositeRule */
	protected function getRule(): Rule
	{
		// @phpstan-ignore argument.type (Rule is not covariant in its node type)
		return new CompositeRule([
			self::getContainer()->getByType(FormExistenceCheckConstantRule::class),
			self::getContainer()->getByType(IssetRule::class),
			self::getContainer()->getByType(NullCoalesceRule::class),
		]);
	}

	public function testACheckIsReportedOnce(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/DecidedExistenceCheck.php'], [
			["Form component 'a' on left side of ?? always exists.", 26],
			["Form component 'a' in isset() always exists.", 27],
			["Form component 'a' in isset() always exists.", 40],
			["Offset 'a' on array{a: int} in isset() always exists and is not nullable.", 40],
			["Offset 'a' on array{a: int} on left side of ?? always exists and is not nullable.", 41],
			['Offset \'a\' on ' . AppForm::class . ' in isset() always exists and is not nullable.', 43],
			['Offset \'a\' on ' . AppForm::class . ' on left side of ??= always exists and is not nullable.', 44],
			['Offset \'some\' on ' . AppForm::class . ' in isset() always exists and is not nullable.', 56],
			['Offset \'some\' on ' . AppForm::class . ' on left side of ?? always exists and is not nullable.', 57],
		]);
	}

}
