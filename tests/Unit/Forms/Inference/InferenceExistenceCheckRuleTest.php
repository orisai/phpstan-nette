<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceExistenceCheckRuleTest extends InferenceRuleTest
{

	/** @return FormShapeUnknownAccessRule */
	protected function getRule(): Rule
	{
		return new FormShapeUnknownAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
			self::getContainer()->getByType(ReflectionProvider::class),
			self::getContainer()->getService('orisai.nette.component.childExistence'),
			self::getContainer()->getService('orisai.nette.forms.tracedShapes'),
		);
	}

	public function testExistenceChecks(): void
	{
		// EC-16, EC-19, EC-21, EC-23, EC-24 and EC-25 report nothing: a name the replicator's own children lack, or open
		// own children do not know, is a row its createComponent() creates (owner's ruling 2026-11-27).
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ExistenceCheck.php'],
			[
				[
					"Form component 'nope' does not exist.",
					59,
				],
				[
					"Form component 'nope' does not exist.",
					67,
				],
				[
					"Form component 'nope' does not exist.",
					75,
				],
				[
					"Form component 'nope' does not exist.",
					305,
				],
				[
					"Form component 'nope' does not exist.",
					337,
				],
				["Form component 'nope' may not exist.", 349, 'The form shape is open. Form shape opened by: container_reference. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' may not exist.", 360, 'The form shape is open. Form shape opened by: container_reference. Check it with isset() or getComponent($name, false) first.'],
			],
		);
	}

}
