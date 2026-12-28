<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Support\Tag\TagCheckRule;
use PHPStan\Rules\Rule;

/**
 * @extends InferenceRuleTest<TagCheckRule>
 */
final class InferenceTagCheckClosedRuleTest extends InferenceRuleTest
{

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-tag-check-closed.neon'];
	}

	/** @return TagCheckRule */
	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(TagCheckRule::class);
	}

	public function testAWizardNothingExtendsNeedsAStep(): void
	{
		$fixtures = __DIR__ . '/Fixtures/Rule/TagCheckClosed/';
		$this->analyse([$fixtures . 'ExtendedWizard.php', $fixtures . 'StepsWizard.php'], []);
		$this->analyse([$fixtures . 'UnextendedWizard.php'], [
			[
				'@orisai-nette-form-wizard has no effect: Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule'
					. '\TagCheckClosed\UnextendedWizard has no method createStep1() creating the first step.',
				6,
			],
		]);
	}

}
