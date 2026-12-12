<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Nette\Application\UI\Form as UiForm;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use OriPhpstan\Nette\Component\Tree\ComponentArgumentCollector;
use OriPhpstan\Nette\Component\Tree\ComponentRemovalCollector;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormCloneRule;
use OriPhpstan\Nette\Forms\Rule\TypedCloneJudgementRule;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedAbstract;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedConcrete;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverridden;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAbstractFactory;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAbstractFactoryFirst;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAbstractFactorySecond;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAbstractMixed;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAbstractMixedText;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAdded;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideAnonymous;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideBetween;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideBetweenLeaf;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideChain;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideChainLeaf;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideChainMid;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideFormAdd;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideFormAddSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideHelper;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideInterface;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideInterfaceImpl;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideNonForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideNonFormSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideRead;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideReadSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideRequired;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideRequiredText;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideSubclassOnly;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideTrait;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideTraitSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnextended;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnextendedAbstract;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnion;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnionSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnreadable;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverrideUnreadableSub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverriding;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedPlain;
use function array_map;
use function assert;
use function glob;
use function implode;
use function sprintf;

/**
 * @extends InferenceRuleTest<JudgedRule>
 */
final class InferenceFormCloneClosedRuleTest extends InferenceRuleTest
{

	protected function getRule(): Rule
	{
		$parser = self::getContainer()->getService('formShapeRecordingParser');
		assert($parser instanceof Parser);
		$clonedChildren = self::getContainer()->getService('orisai.nette.component.clonedChildren');
		assert($clonedChildren instanceof ClonedChildren);

		return new JudgedRule(
			new FormCloneRule(
				TestGuard::of(self::getContainer()),
				true,
				self::getContainer()->getByType(ContainerModel::class),
				$parser,
				self::getContainer()->getByType(FormShapeCache::class),
				self::getContainer()->getByType(ReflectionProvider::class),
				$clonedChildren,
			),
			new TypedCloneJudgementRule(),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-clone-closed.neon'];
	}

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(ComponentRemovalCollector::class),
			self::getContainer()->getByType(ComponentArgumentCollector::class),
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	public function testAPresenceCheckOnThisInAClosedProjectReadsTheSubclasses(): void
	{
		$files = glob(__DIR__ . '/Fixtures/ClosedCheckedNames/*.php');
		assert($files !== false);
		$this->analyse($files, [
			// A value of the class may be of the subclass declaring the form's factory.
			[self::possible(ClosedOverrideSubclassOnly::class), 12, self::mayHold()],
			[
				self::certain(ClosedOverrideInterface::class),
				13,
				self::onlyFormsUnder('form') . self::concrete(
					ClosedOverrideInterface::class,
					ClosedOverrideInterfaceImpl::class,
				),
			],
			[
				self::certain(ClosedAbstract::class),
				14,
				self::onlyFormsUnder('form') . self::concrete(ClosedAbstract::class, ClosedConcrete::class),
			],
			[
				self::certain(ClosedOverridden::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(ClosedOverridden::class, ClosedOverriding::class),
			],
			[self::possible(ClosedOverrideAdded::class), 14, self::mayHold()],
			[
				self::possible(ClosedOverrideAnonymous::class),
				14,
				self::mayHold('an anonymous subclass overrides createComponentForm()'),
			],
			[
				self::certain(ClosedOverrideBetween::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(
					ClosedOverrideBetween::class,
					ClosedOverrideBetweenLeaf::class,
				),
			],
			[
				self::certain(ClosedOverrideChain::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(
					ClosedOverrideChain::class,
					ClosedOverrideChainLeaf::class,
					ClosedOverrideChainMid::class,
				),
			],
			[
				self::certain(ClosedOverrideFormAdd::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(
					ClosedOverrideFormAdd::class,
					ClosedOverrideFormAddSub::class,
				),
			],
			[
				self::certain(ClosedOverrideRead::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(
					ClosedOverrideRead::class,
					ClosedOverrideReadSub::class,
				),
			],
			[
				self::certain(ClosedOverrideTrait::class),
				14,
				self::onlyFormsUnder('form') . self::overriding(
					ClosedOverrideTrait::class,
					ClosedOverrideTraitSub::class,
				),
			],
			[
				self::certain(ClosedOverrideUnextended::class),
				14,
				self::onlyFormsUnder('form') . self::unextended(ClosedOverrideUnextended::class),
			],
			[
				self::possible(ClosedOverrideUnreadable::class),
				14,
				self::mayHold(self::notKnown(ClosedOverrideUnreadableSub::class)),
			],
			[
				self::certain(ClosedPlain::class),
				14,
				self::onlyFormsUnder('form') . self::unextended(ClosedPlain::class),
			],
			[
				self::certain(ClosedOverrideAbstractFactory::class),
				15,
				self::onlyFormsUnder('form') . self::concrete(
					ClosedOverrideAbstractFactory::class,
					ClosedOverrideAbstractFactoryFirst::class,
					ClosedOverrideAbstractFactorySecond::class,
				),
			],
			[
				self::possible(ClosedOverrideAbstractMixed::class),
				15,
				self::mayHold(self::notKnown(ClosedOverrideAbstractMixedText::class)),
			],
			[self::possible(ClosedOverrideHelper::class), 15, self::mayHold()],
			[
				self::possible(ClosedOverrideNonForm::class),
				15,
				self::mayHold(self::notKnown(ClosedOverrideNonFormSub::class)),
			],
			[
				self::possible(ClosedOverrideRequired::class),
				15,
				self::mayHold(self::notKnown(ClosedOverrideRequiredText::class)),
			],
			[self::possible(ClosedOverrideUnextendedAbstract::class), 15, self::mayHold()],
			[
				self::possible(ClosedOverrideUnion::class),
				15,
				self::mayHold(self::notKnown(ClosedOverrideUnionSub::class)),
			],
		]);
	}

	private static function concrete(string $class, string ...$subclasses): string
	{
		return sprintf(' Closed project: the concrete subclasses of %s are %s.', $class, implode(', ', $subclasses));
	}

	private static function overriding(string $class, string ...$subclasses): string
	{
		return sprintf(
			' Closed project: the concrete subclasses of %s that may run another createComponentForm(), createComponent() or constructor are %s.',
			$class,
			implode(', ', $subclasses),
		);
	}

	private static function unextended(string $class): string
	{
		return sprintf(
			' Closed project: no class extends %s. Closed project: no subclass of %s overrides createComponentForm().',
			$class,
			$class,
		);
	}

	private static function notKnown(string $subclass): string
	{
		return sprintf("the subclass %s may hold a component under 'form' not known to be a form", $subclass);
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

	private static function onlyFormsUnder(string ...$names): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached to it here on every path: every component it may hold under %s is a form (what its factory creates and the analysed code adds there); assumes code outside the analysed files adds nothing there.',
			UiForm::class,
			implode(' and ', array_map(static fn (string $name): string => "'" . $name . "'", $names)),
		);
	}

	private static function mayHold(?string $reason = null): string
	{
		return 'A component-model container clones its attached children, and a form may be one of them'
			. ($reason === null ? '.' : ': ' . $reason . '.');
	}

}
