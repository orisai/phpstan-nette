<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceReadPointRuleTest extends InferenceRuleTest
{

	private const SOME_PATHS = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';

	/** @return FormShapeUnknownAccessRule */
	protected function getRule(): Rule
	{
		return new FormShapeUnknownAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	public function testTheReadPoint(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReadPointGuards.php'],
			[
				["Form component 'submit' may not exist.", 32, self::SOME_PATHS],
				["Form component 'top' may not exist.", 35, self::SOME_PATHS],
				["Form component 'rows' may not exist.", 56, self::SOME_PATHS],
				["Form component 'submit' may not exist.", 93, self::SOME_PATHS],
				["Form component 'submit' may not exist.", 97, self::SOME_PATHS],
			],
		);
	}

	public function testOutsideANamespaceAndInAScript(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/read-point-global.php'],
			[
				["Form component 'cancel' may not exist.", 18, self::SOME_PATHS],
				["Form component 'group' may not exist.", 35, self::SOME_PATHS],
			],
		);
	}

}
