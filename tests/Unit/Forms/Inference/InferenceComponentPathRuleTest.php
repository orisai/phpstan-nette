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

	public function testARowReadByALiteralNameMayNotExist(): void
	{
		$tip = 'A replicator holds the rows its defaults and the request give, none to many. Iterate the rows, or check it'
			. ' with isset() or getComponent($name, false) first.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/ReplicatorRowRead.php'], [
			["Form component '0' may not exist.", 15, $tip],
			["Form component '0' may not exist.", 16, $tip],
			["Form component 'rows-1-name' may not exist.", 17, $tip],
			["Form component '2' may not exist.", 18, $tip],
			["Form component 'rows-3' may not exist.", 19, $tip],
			["Form component 'first' may not exist.", 21, $tip],
			["Form component '6' may not exist.", 59, $tip],
			["Form component '0' may not exist.", 68, $tip],
		]);
	}

	public function testComponentPathAccess(): void
	{
		$invalid = 'A component name must be a non-empty alphanumeric string.';
		$row = 'A replicator holds the rows its defaults and the request give, none to many. Iterate the rows, or check it'
			. ' with isset() or getComponent($name, false) first.';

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
				["Form component '0-x' may not exist.", 203, $row],
				["Form component 'rows-0-x' may not exist.", 204, $row],
				["Form component '0' may not exist.", 205, $row],
				["Form component '0' may not exist.", 206, $row],
				["Form component 'rows-nope' may not exist.", 219, $row],
				["Form component 'nope-x' does not exist.", 244],
				[
					"Form component 'outer-a' may not exist.",
					269,
					'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.',
				],
			],
		);
	}

}
