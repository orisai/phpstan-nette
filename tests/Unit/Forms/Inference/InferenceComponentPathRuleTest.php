<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ComponentPathAccess;

/**
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceComponentPathRuleTest extends InferenceRuleTest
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
			self::getContainer()->getService('orisai.nette.forms.scopedBodies'),
		);
	}

	public function testARowReadByALiteralNameExistsWhereTheReadCreatesIt(): void
	{
		$tip = 'The replicator holds the rows added to it, and a read creates none. Iterate the rows, or check it with'
			. ' isset() or getComponent($name, false) first.';
		$somePaths = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/ReplicatorRowRead.php'], [
			["Form component 'nope' does not exist.", 77],
			["Form component 'rows-0-nope' does not exist.", 78],
			["Form component '0-nope' does not exist.", 79],
			["Form component '0-nope' does not exist.", 80],
			["Form component 'sometimes' may not exist.", 81, $somePaths],
			["Form component 'rows-0-sometimes' may not exist.", 82, $somePaths],
			["Form component 'no.pe' does not exist.", 83],
			[
				"Form component 'rows-0-name' may not exist.",
				95,
				'The form holds the replicator on some paths only. Check it with isset() or getComponent($name, false) first.',
			],
			["Form component '0' may not exist.", 105, $tip],
			["Form component 'rows-0-name' may not exist.", 106, $tip],
			["Form component '1' may not exist.", 107, $tip],
		]);
	}

	public function testComponentPathAccess(): void
	{
		$invalid = 'A component name must be a non-empty alphanumeric string.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ComponentPathAccess.php'],
			[
				["Form component 'nope-x' does not exist.", 30],
				["Form component 'nope' does not exist.", 40],
				["Form component 'outer-nope' does not exist.", 50],
				["Form component 'outer-mid-nope' does not exist.", 85],
				["Form component 'outer-nope-a' does not exist.", 96],
				[
					"Form component 'nope-x' may not exist.",
					118,
					'The form shape is open. Form shape opened by: dynamic_name. Check it with isset() or getComponent($name, false) first.',
				],
				["Form component path 'outer-' has an invalid segment ''.", 130, $invalid],
				["Form component path '-a' has an invalid segment ''.", 139, $invalid],
				["Form component path 'outer--a' has an invalid segment ''.", 149, $invalid],
				["Form component path '-' has an invalid segment ''.", 158, $invalid],
				["Form component path 'nope-' has an invalid segment ''.", 169, $invalid],
				["Form component path 'nope-' has an invalid segment ''.", 180, $invalid],
				["Form component 'a b' does not exist.", 190],
				["Form component 'nope-x' does not exist.", 244],
				[
					"Form component 'outer-a' may not exist.",
					269,
					'The form holds it on some paths only. ' . ComponentPathAccess::class
						. "::cp22() adds it to 'outer' on some paths only."
						. ' Check it with isset() or getComponent($name, false) first.',
				],
			],
		);
	}

}
