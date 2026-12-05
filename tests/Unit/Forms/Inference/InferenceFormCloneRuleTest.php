<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormCloneRule;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneAttached;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneConstructed;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneConstructing;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneGuarded;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneHolding;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneMonitored;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneParentForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneUnderChild;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Conditional;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Early;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Extending;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Handing;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Holding;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Open;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Removing;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\TraitRemoving;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\Unsetting;
use function assert;
use function implode;
use function sprintf;
use const PHP_VERSION_ID;

/**
 * @extends InferenceRuleTest<FormCloneRule>
 */
final class InferenceFormCloneRuleTest extends InferenceRuleTest
{

	/** @return FormCloneRule */
	protected function getRule(): Rule
	{
		$parser = self::getContainer()->getService('formShapeRecordingParser');
		assert($parser instanceof Parser);
		$clonedChildren = self::getContainer()->getService('orisai.nette.component.clonedChildren');
		assert($clonedChildren instanceof ClonedChildren);

		return new FormCloneRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
			$parser,
			self::getContainer()->getByType(FormShapeCache::class),
			self::getContainer()->getByType(ReflectionProvider::class),
			$clonedChildren,
		);
	}

	public function testACloneOfAFormsContainerThrows(): void
	{
		$certain = static fn (string $class): string => sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
		$possible = static fn (string $class): string => sprintf(
			'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
		$mayBeForm = 'The object may be a form or a container of one.';

		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneSubject.php'], [
			[$certain(Form::class), 28],
			[$certain(UiForm::class), 29],
			[$certain(Container::class), 30],
			[$possible(IComponent::class), 31, $mayBeForm],
			[$certain(Replicator::class), 32],
			[$possible(Form::class . '|' . stdClass::class), 33, $mayBeForm],
			[$possible(IComponent::class), 39, $mayBeForm],
			[
				$possible(FormCloneHolding::class),
				40,
				'A component-model container clones its attached children, and a form may be one of them.',
			],
			[$certain(FormCloneParentForm::class), 47],
			[$certain(Form::class), 64],
			[$certain(Form::class), 69],
			[$certain(Form::class), 75],
		]);
	}

	public function testAControlIsCertainWhereTheTraceProvesAFormAttachedAtTheClone(): void
	{
		$certain = static fn (string $class): string => sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
		$possible = static fn (string $class): string => sprintf(
			'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
		$attached = sprintf(
			'A component-model container clones its attached children, and %s is attached to it here on every path.',
			UiForm::class,
		);
		$mayHold = 'A component-model container clones its attached children, and a form may be one of them.';

		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneAttached.php'], [
			[$certain(FormCloneAttached::class), 15, $attached],
			[$certain(FormCloneAttached::class), 21, $attached],
			[$certain(FormCloneAttached::class), 28, $attached],
			[$certain(FormCloneAttached::class), 34, $attached],
			[$certain(FormCloneHolding::class), 41, $attached],
			[$possible(FormCloneAttached::class), 46, $mayHold],
			[$possible(FormCloneAttached::class), 55, $mayHold],
			[$possible(FormCloneAttached::class), 62, $mayHold],
			[$possible(FormCloneAttached::class), 68, $mayHold],
			[$possible(FormCloneAttached::class), 74, $mayHold],
			[$possible(FormCloneHolding::class), 80, $mayHold],
			[$possible(FormCloneAttached::class), 86, $mayHold],
		]);
	}

	public function testAControlIsCertainWhereTheTraceProvesAFormUnderItsChildren(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneUnderChild.php'], [
			[self::certain(FormCloneUnderChild::class), 14, self::attached()],
			[self::certain(FormCloneUnderChild::class), 20, self::attached()],
			[self::possible(FormCloneUnderChild::class), 26, self::mayHold()],
			[self::possible(FormCloneUnderChild::class), 32, self::mayHold()],
		]);
	}

	public function testAGuardReadingTheChildProvesItThroughTheFactory(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneGuarded.php'], [
			[self::certain(FormCloneGuarded::class), 16, self::attached()],
			[self::certain(FormCloneGuarded::class), 23, self::attached()],
			[self::certain(FormCloneGuarded::class), 30, self::attached()],
			[self::possible(FormCloneGuarded::class), 40, self::mayHold()],
			[self::possible(FormCloneGuarded::class), 47, self::mayHold()],
			[self::possible(FormCloneGuarded::class), 54, self::mayHold()],
		]);
	}

	public function testAConstructorAttachingAFormProvesTheCloneOfAnObjectCreatedHere(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneConstructed.php'], [
			[self::certain(FormCloneConstructed::class), 14, self::attached()],
			[self::certain(FormCloneConstructing::class), 20, self::attached()],
			[self::certain(FormCloneConstructing::class), 25, self::constructed(FormCloneConstructing::class)],
			[self::certain(FormCloneConstructing::class), 40, self::constructed(FormCloneConstructing::class)],
		]);
	}

	public function testTheConstructionOfAFinalClassProvesTheCloneOfAValueOfIt(): void
	{
		$this->analyse([self::typed('Consumer')], [
			[self::certain(Holding::class), 19, self::constructed(Holding::class)],
			[self::certain(Holding::class), 24, self::constructed(Holding::class)],
			[self::certain(Holding::class), 29, self::constructed(Holding::class)],
			[self::certain(Extending::class), 34, self::constructed(Extending::class)],
			[
				self::certain(Holding::class . '|' . Extending::class),
				42,
				self::constructed(Holding::class, Extending::class),
			],
			[self::possible(Open::class), 47, self::mayHold()],
			[self::possible(Conditional::class), 52, self::mayHold()],
			[self::possible(Removing::class), 57, self::mayHold()],
			[self::possible(Unsetting::class), 62, self::mayHold()],
			[self::possible(TraitRemoving::class), 67, self::mayHold()],
			[self::possible(Holding::class . '|' . Open::class), 75, self::mayHold()],
			[self::certain(Early::class), 80, self::constructed(Early::class)],
		]);
		$this->analyse([self::typed('Holding')], [
			[self::certain(Holding::class), 18, self::constructed(Holding::class)],
		]);
		$this->analyse([self::typed('Extending')], [
			[self::certain(Extending::class), 15, self::constructed(Extending::class)],
		]);
		$this->analyse([self::typed('Conditional')], [
			[self::possible(Conditional::class), 20, self::mayHold()],
		]);
		$this->analyse([self::typed('Removing')], [
			[self::possible(Removing::class), 23, self::mayHold()],
		]);
		$this->analyse([self::typed('Early')], [
			[self::possible(Early::class), 22, self::mayHold()],
		]);
		$this->analyse([self::typed('CopyingListener')], [
			[self::possible(Handing::class), 13, self::mayHold()],
		]);
	}

	public function testAMonitorCallbackOfAFormProvesTheCloneOfTheAncestorItReceives(): void
	{
		$monitoring = sprintf(
			'A component-model container clones its attached children, and %s monitoring it is attached to it when the callback runs.',
			UiForm::class,
		);
		$unknownChain = sprintf(
			'A component-model container clones its attached children, and %s monitoring it is attached under it when the callback runs, through children not known to clone theirs.',
			UiForm::class,
		);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneMonitored.php'], [
			[self::certain(FormCloneMonitored::class), 14, $monitoring],
			[self::possible(FormCloneMonitored::class), 20, $unknownChain],
			[self::possible(FormCloneMonitored::class), 26, $unknownChain],
			[self::possible(FormCloneMonitored::class), 34, self::mayHold()],
			[self::possible(FormCloneMonitored::class), 41, self::mayHold()],
			[self::possible(FormCloneMonitored::class), 48, self::mayHold()],
			[self::possible(FormCloneMonitored::class), 55, self::mayHold()],
			[self::possible(FormCloneMonitored::class), 61, self::mayHold()],
			[self::certain(FormCloneMonitored::class), 66, $monitoring],
			[self::possible(FormCloneMonitored::class), 71, $unknownChain],
			[self::possible(FormCloneHolding::class), 76, $unknownChain],
		]);
	}

	public function testACatchOutsideAMethodTakesTheException(): void
	{
		$message = sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			Form::class,
			NotImplementedException::class,
		);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneCaughtOutsideMethods.php'], [
			[$message, 25],
			[$message, 43],
		]);
	}

	public function testAControlOfAFormIsClonedDetachedAndNotReported(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneControls.php'], [
			[
				sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					Container::class,
					NotImplementedException::class,
				),
				30,
			],
		]);
	}

	public function testACloneWithOfAFormThrows(): void
	{
		if (PHP_VERSION_ID < 80_500) {
			self::markTestSkipped('clone() with properties needs PHP 8.5.');
		}

		$message = sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			Form::class,
			NotImplementedException::class,
		);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneWithSubject.php'], [
			[$message, 12],
			[$message, 13],
		]);
	}

	private static function certain(string $class): string
	{
		return sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
	}

	private static function possible(string $class): string
	{
		return sprintf(
			'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
	}

	private static function attached(): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached to it here on every path.',
			UiForm::class,
		);
	}

	private static function typed(string $name): string
	{
		return __DIR__ . '/Fixtures/Rule/Typed/' . $name . '.php';
	}

	private static function constructed(string ...$classes): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached on every path by the constructor of the final %s, whose own code removes no child; assumes no code outside the class removes it.',
			UiForm::class,
			implode(' or ', $classes),
		);
	}

	private static function mayHold(): string
	{
		return 'A component-model container clones its attached children, and a form may be one of them.';
	}

}
