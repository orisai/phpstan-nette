<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\ChoicePartKeyRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<ChoicePartKeyRule>
 */
final class InferenceChoicePartKeyRuleTest extends InferenceRuleTest
{

	/** @return ChoicePartKeyRule */
	protected function getRule(): Rule
	{
		return new ChoicePartKeyRule(TestGuard::of(self::getContainer()), true, self::createReflectionProvider());
	}

	public function testUnknownItemKeyIsReportedWhereNetteThrows(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ChoicePartKey.php'],
			InstalledVersionsGuard::satisfies('nette/forms', '^3.3')
				? [
					["Item 'xl' does not exist in field 'size', getControlPart() throws.", 17],
					["Item 'xl' does not exist in field 'size', getLabelPart() throws.", 18],
					["Item 'c' does not exist in field 'tags', getLabelPart() throws.", 28],
					["Item 'xl' does not exist in the field, getControlPart() throws.", 53],
				]
				: [],
		);
	}

}
