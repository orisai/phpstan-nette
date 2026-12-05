<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * A handler hands the object it was registered on to the helpers it calls (the owner's ruling of 2026-11-28).
 *
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceHandlerHelperFormRuleTest extends InferenceRuleTest
{

	private const OPEN = 'The form shape is open. Form shape opened by: unresolved_origin. Check it with isset() or getComponent($name, false) first.';

	private const SOME_PATHS = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';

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

	public function testAHandlersFormReachesTheHelpersItCalls(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/HandlerHelperForm.php'],
			[
				["Form component 'nope' does not exist.", 43],
				["Form component 'first' may not exist.", 79, self::SOME_PATHS],
				["Form component 'neither' does not exist.", 80],
				["Form component 'name' may not exist.", 118, self::SOME_PATHS],
				["Form component 'nope' may not exist.", 119, self::OPEN],
				["Form component 'nope' may not exist.", 152, self::OPEN],
				["Form component 'nope' does not exist.", 180],
				["Form component 'missing' does not exist.", 191],
			],
		);
	}

	public function testAReadTheHandlerMakesBeforeHandingTheFormOnDoesNotHideTheHelpersReads(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/HandlerHelperVariations.php'],
			[
				["Form component 'direct' does not exist.", 24],
				["Form component 'helper' does not exist.", 30],
				["Form component 'helper' does not exist.", 55],
				["Form component 'helper' does not exist.", 81],
				["Form component 'direct' does not exist.", 102],
				["Form component 'helper' does not exist.", 107],
				["Form component 'direct' does not exist.", 127],
				["Form component 'helper' does not exist.", 133],
				["Form component 'direct' does not exist.", 153],
				["Form component 'helper' does not exist.", 159],
				["Form component 'direct' does not exist.", 184],
				["Form component 'helper' does not exist.", 190],
				["Form component 'direct' does not exist.", 210],
				["Form component 'helper' does not exist.", 216],
			],
		);
	}

	public function testTheArgumentAnEventPassesItsObjectAtIsTheSender(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/HandlerSenderEvents.php'],
			[
				["Form component 'nope' does not exist.", 30],
				["Form component 'nope' does not exist.", 35],
				["Form component 'nope' does not exist.", 40],
				["Form component 'nope' does not exist.", 45],
				["Form component 'first' may not exist.", 79, self::SOME_PATHS],
				["Form component 'neither' does not exist.", 80],
			],
		);
	}

}
