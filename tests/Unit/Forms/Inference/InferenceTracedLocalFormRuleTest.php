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
final class InferenceTracedLocalFormRuleTest extends InferenceRuleTest
{

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-traced.neon'];
	}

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
		// EC-21, EC-23 and EC-24 report nothing: the trace follows the button chained onto the replicator the old engine's
		// in-file walk loses (InferenceExistenceCheckRuleTest pins the old engine's possiblyNoSuchComponent there). EC-33
		// is certain: the trace reads setDefaults() on the container pulled into a local, which adds no component.
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ExistenceCheck.php'],
			[
				["Form component 'nope' does not exist.", 59],
				["Form component 'nope' does not exist.", 67],
				["Form component 'nope' does not exist.", 75],
				["Form component 'nope' does not exist.", 154],
				["Form component 'nope' does not exist.", 197],
				["Form component 'rep-nope' does not exist.", 269],
				["Form component 'nope' does not exist.", 305],
				["Form component 'nope' does not exist.", 337],
				["Form component 'nope' may not exist.", 349, 'The form shape is open. Form shape opened by: container_reference. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' does not exist.", 360],
			],
		);
	}

	public function testPositions(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/TracedLocalFormPositions.php'],
			[
				["Form component 'late' does not exist.", 15],
				["Form component 'maybe' may not exist.", 36, 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'first' does not exist.", 59],
			],
		);
	}

	public function testAliasedForms(): void
	{
		// AO-01, AO-02, AO-05 and AO-06 report nothing: the trace follows the alias adding `b`, which the old engine opens
		// the shape for (InferenceAliasedFormRuleTest); the closure stored by AO-08 may run, so its add is possibly there.
		$traced = self::getContainer()->getService('orisai.nette.forms.tracedShapes');
		$before = $traced->tracedBodies();
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/AliasedFormOpen.php'],
			[
				["Form component 'nope' does not exist.", 37],
				["Form component 'nope' does not exist.", 76],
				["Form component 'fromClosure' may not exist.", 88, 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' does not exist.", 100],
			],
		);
		// Every read of a local form asks the trace; each body is traced once.
		self::assertSame(10, $traced->tracedBodies() - $before);
	}

}
