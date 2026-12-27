<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Form;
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
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedAbstract;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedDynamicName;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedFormAdd;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedNullable;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOpen;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOtherAdd;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOutside;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideAbstractFactory;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideAbstractMixed;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideAdded;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideAnonymous;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideBetween;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideChain;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideFormAdd;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideHelper;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideInterface;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideNonForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideRead;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideRequired;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideTrait;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideUnextended;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideUnextendedAbstract;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideUnion;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedOverrideUnreadable;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedTrait;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames\CheckedUnion;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneAttached;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneBranchOutcomes;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneConstructed;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneConstructing;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneDeep17;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneGuarded;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneHolding;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneLaterAdd;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneMonitored;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneMonitorEdges;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneParentForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneReachEdges;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormCloneRefusedArms;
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
use function array_map;
use function assert;
use function glob;
use function implode;
use function sprintf;
use const PHP_VERSION_ID;

/**
 * @extends InferenceRuleTest<JudgedRule>
 */
final class InferenceFormCloneRuleTest extends InferenceRuleTest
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
		return [__DIR__ . '/phpstan-clone.neon'];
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

	public function testAnOverrideOfCloneIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneOneLine.php'], []);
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
			[$certain(FormCloneAttached::class), 28, self::onlyFormsUnder('form')],
			[$certain(FormCloneAttached::class), 34, self::onlyFormsUnder('form')],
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
			[self::possible(FormCloneUnderChild::class), 14, self::mayHold()],
			[self::possible(FormCloneUnderChild::class), 20, self::mayHold()],
			[self::possible(FormCloneUnderChild::class), 26, self::mayHold()],
			[self::possible(FormCloneUnderChild::class), 32, self::mayHold()],
		]);
	}

	public function testAGuardReadingTheChildProvesItThroughTheFactory(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneGuarded.php'], [
			[self::certain(FormCloneGuarded::class), 16, self::onlyFormsUnder('form')],
			[self::certain(FormCloneGuarded::class), 23, self::onlyFormsUnder('form')],
			[self::possible(FormCloneGuarded::class), 30, self::mayHold()],
			[self::certain(FormCloneGuarded::class), 40, self::onlyFormsUnder('added')],
			[self::possible(FormCloneGuarded::class), 47, self::mayHold()],
			[self::possible(FormCloneGuarded::class), 54, self::mayHold()],
		]);
	}

	public function testAReadOnThisGivesWhatAMethodRunningBeforeMayHaveAdded(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneLaterAdd.php'], [
			[self::possible(FormCloneLaterAdd::class), 20, self::mayHold()],
			[self::possible(FormCloneLaterAdd::class), 26, self::mayHold()],
		]);
	}

	public function testAPresenceCheckOnThisIsJudgedByEveryAddUnderTheName(): void
	{
		$files = glob(__DIR__ . '/Fixtures/Rule/CheckedNames/*.php');
		assert($files !== false);
		$this->analyse($files, [
			// A subclass overriding the factory and an abstract class keep it possible in an open project; a value of a
			// class reads only the factories its class declares (CheckedOverrideSubclassOnly: none).
			[self::possible(CheckedOverrideInterface::class), 13, self::mayHold()],
			[self::possible(CheckedAbstract::class), 14, self::mayHold()],
			[self::certain(CheckedForm::class), 14, self::onlyFormsUnder('form')],
			[self::possible(CheckedOpen::class), 14, self::mayHold()],
			[self::possible(CheckedOutside::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideAdded::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideAnonymous::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideBetween::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideChain::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideFormAdd::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideRead::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideTrait::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideUnextended::class), 14, self::mayHold()],
			[self::possible(CheckedOverrideUnreadable::class), 14, self::mayHold()],
			[self::certain(CheckedTrait::class), 15, self::onlyFormsUnder('form')],
			[self::possible(CheckedOverrideAbstractFactory::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideAbstractMixed::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideHelper::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideNonForm::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideRequired::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideUnextendedAbstract::class), 15, self::mayHold()],
			[self::possible(CheckedOverrideUnion::class), 15, self::mayHold()],
			[self::certain(CheckedNullable::class), 16, self::onlyFormsUnder('form')],
			[self::possible(CheckedUnion::class), 17, self::mayHold()],
			[self::certain(CheckedFormAdd::class), 19, self::onlyFormsUnder('form')],
			[self::possible(CheckedDynamicName::class), 20, self::mayHold()],
			[self::possible(CheckedOtherAdd::class), 20, self::mayHold()],
		]);
	}

	public function testAGuardProvesWhatTheBranchIsEnteredOn(): void
	{
		$certain = self::certain(FormCloneBranchOutcomes::class);
		$possible = self::possible(FormCloneBranchOutcomes::class);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneBranchOutcomes.php'], [
			[$certain, 21, self::attached()],
			[$certain, 33, self::attached()],
			[$certain, 45, self::attached()],
			[$certain, 56, self::attached()],
			[$certain, 68, self::attached()],
			[$certain, 80, self::attached()],
			[$possible, 91, self::mayHold()],
			[$possible, 103, self::mayHold()],
			[$possible, 134, self::mayHold()],
			[$possible, 147, self::mayHold()],
			[$certain, 161, self::attached()],
			[$possible, 174, self::mayHold()],
			[$possible, 187, self::mayHold()],
			[$possible, 200, self::mayHold()],
			[$possible, 213, self::mayHold()],
			[$certain, 226, self::attached()],
			[self::certain(FormCloneHolding::class), 238, self::attached()],
			[self::certain(FormCloneHolding::class), 250, self::attached()],
			[$certain, 261, self::onlyFormsUnder('added')],
			[self::possible(FormCloneHolding::class), 273, self::mayHold()],
			[self::possible(FormCloneHolding::class), 286, self::mayHold()],
		]);
	}

	/**
	 * An arm the trace proves no path enters reports no class-level possible clone; an arm refused on some paths only,
	 * or decided without assume(), stays.
	 */
	public function testAnArmEveryPathIsRefusedReportsNoClassLevelClone(): void
	{
		$possible = self::possible(FormCloneRefusedArms::class);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneRefusedArms.php'], [
			[$possible, 92, self::mayHold()],
			[$possible, 104, self::mayHold()],
			[$possible, 112, self::mayHold()],
			[self::certain(UiForm::class), 121],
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

	/**
	 * A removal in the analysed files that may detach the form from an object of the class keeps the clone possible,
	 * naming the first one; one that cannot reach it keeps it certain.
	 */
	public function testARemovalInTheAnalysedFilesKeepsTheCloneOfAValueOfAFinalClassPossible(): void
	{
		$possible = self::possible(Holding::class);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesExactly')], [
			[$possible, 10, self::removedAt('RemovesExactly.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesBySupertype')], [
			[$possible, 10, self::removedAt('RemovesBySupertype.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovalHelper'), self::typed('RemovesInTrait')], [
			[$possible, 10, self::removedAt('RemovalHelper.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesDynamically')], [
			[$possible, 10, self::removedAt('RemovesDynamically.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('DetachesForm')], [
			[$possible, 10, self::removedAt('DetachesForm.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesUnrelated')], [
			[self::certain(Holding::class), 10, self::constructed(Holding::class)],
		]);
	}

	/**
	 * The receiver and the child of a removal typed `mixed` count as an add's do: a declared `mixed` is data, an
	 * untyped value only where a component shows.
	 */
	public function testTheReceiverOfARemovalFollowsTheRulingsOnMixed(): void
	{
		$possible = self::possible(Holding::class);
		$certain = [self::certain(Holding::class), 10, self::constructed(Holding::class)];
		$this->analyse([self::typed('Cloning'), self::typed('RemovesData')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('UntypedHelper')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesWithEvidence')], [
			[$possible, 10, self::removedAt('RemovesWithEvidence.php')],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('UntypedHelper'), self::typed('GivesComponent')], [
			[
				$possible,
				10,
				self::removedAt(
					'UntypedHelper.php (an untyped parameter given a component in ' . self::fixture(
						'GivesComponent.php',
					) . ')',
				),
			],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesByWideTypes')], [
			[$possible, 10, self::removedAt('RemovesByWideTypes.php', 2)],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('RemovesFromComponentProperty')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('NamesInArray')], [
			[$possible, 10, self::removedAt('NamesInArray.php')],
		]);
	}

	/**
	 * An untyped property is data unless a write the code allowed to write it makes shows a component or cannot be
	 * judged.
	 */
	public function testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent(): void
	{
		$possible = self::possible(Holding::class);
		$certain = [self::certain(Holding::class), 10, self::constructed(Holding::class)];
		$this->analyse([self::typed('Cloning'), self::typed('UntypedDataProperties')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('UntypedComponentProperties')], [
			[$possible, 10, self::removedAt('UntypedComponentProperties.php', 8)],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('UntypedPropertySetter')], [$certain]);
		$this->analyse(
			[self::typed('Cloning'), self::typed('UntypedPropertySetter'), self::typed('GivesPropertyComponent')],
			[
				[
					$possible,
					10,
					self::removedAt(
						'UntypedPropertySetter.php (an untyped parameter given a component in ' . self::fixture(
							'GivesPropertyComponent.php',
						) . ')',
					),
				],
			],
		);
	}

	/**
	 * A collection of components is no component, an element of it is one by its type wherever PHPStan gives it,
	 * followed one hop into an untyped parameter.
	 */
	public function testCollectionsOfComponentsAndTheirElements(): void
	{
		$possible = self::possible(Holding::class);
		$certain = [self::certain(Holding::class), 10, self::constructed(Holding::class)];
		$this->analyse([self::typed('Cloning'), self::typed('CollectionsOfComponents')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('ElementsOfCollections')], [
			[$possible, 10, self::removedAt('ElementsOfCollections.php', 10)],
		]);
		$this->analyse([self::typed('Cloning'), self::typed('ElementHelper')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('ElementHelper'), self::typed('GivesElements')], [
			[
				$possible,
				10,
				self::removedAt(
					'ElementHelper.php (an untyped parameter given a collection of components in ' . self::fixture(
						'GivesElements.php',
					) . ')',
					1,
				),
			],
		]);
	}

	/**
	 * What a removal reads of an untyped parameter counts once a call gives the parameter a component or a collection
	 * of them.
	 */
	public function testWhatARemovalReadsOfAnUntypedParameterCounts(): void
	{
		$certain = [self::certain(Holding::class), 10, self::constructed(Holding::class)];
		$this->analyse([self::typed('Cloning'), self::typed('DeepHelper')], [$certain]);
		$this->analyse([self::typed('Cloning'), self::typed('DeepHelper'), self::typed('GivesDeep')], [
			[
				self::possible(Holding::class),
				10,
				self::removedAt(
					'DeepHelper.php (an untyped parameter given a component in ' . self::fixture(
						'GivesDeep.php',
					) . ')',
					2,
				),
			],
		]);
	}

	/**
	 * A removal behind an untyped parameter that is passed on may be of the component the parameter is given.
	 */
	public function testAParameterPassedOnMayRemoveFromWhatItIsGiven(): void
	{
		$certain = [self::certain(Holding::class), 10, self::constructed(Holding::class)];
		$possible = [
			self::possible(Holding::class),
			10,
			self::removedAt(
				'PassingHelper.php (an untyped parameter given a component in ' . self::fixture('GivesPassedOn.php')
					. ', passed on to code the analysis does not follow)',
			),
		];
		$this->analyse([self::typed('Cloning'), self::typed('PassingHelper')], [$certain]);
		foreach (['GivesPassedOn' => $possible, 'GivesNotPassedOn' => $certain] as $gives => $expected) {
			$this->analyse([self::typed('Cloning'), self::typed('PassingHelper'), self::typed($gives)], [$expected]);
		}
	}

	/**
	 * An element removed from a component given to a parameter is a child of any class, so it may be a child between.
	 */
	public function testAnElementOfAComponentGivenIsAnyChild(): void
	{
		$this->analyse(
			[self::typed('Cloning'), self::typed('ElementHelper'), self::typed('GivesComponentToElementHelper')],
			[
				[
					self::possible(Holding::class),
					10,
					self::removedAt(
						'ElementHelper.php (an untyped parameter given a component in ' . self::fixture(
							'GivesComponentToElementHelper.php',
						) . ')',
					),
				],
			],
		);
	}

	public function testAnUntypedPromotedPropertyOfAComponentCounts(): void
	{
		if (PHP_VERSION_ID < 80000) {
			self::markTestSkipped('Constructor promotion needs PHP 8.0.');
		}

		$this->analyse([self::typed('Cloning'), self::typed('UntypedPromotedProperty')], [
			[self::possible(Holding::class), 10, self::removedAt('UntypedPromotedProperty.php')],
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

	public function testAMonitorCallbackProvesNothingOutsideItsLiteralForms(): void
	{
		$unknownChain = sprintf(
			'A component-model container clones its attached children, and %s monitoring it is attached under it when the callback runs, through children not known to clone theirs.',
			UiForm::class,
		);
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneMonitorEdges.php'], [
			[self::possible(FormCloneMonitorEdges::class), 16, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 21, $unknownChain],
			[self::possible(FormCloneMonitorEdges::class), 26, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 31, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 36, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 41, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 51, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 59, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 68, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 73, self::mayHold()],
			[self::possible(FormCloneMonitorEdges::class), 78, self::mayHold()],
		]);
	}

	public function testAClassWhoseCloneCannotBeFollowedIsPossible(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneReachEdges.php'], [
			[self::possible(FormCloneDeep17::class), 14, 'The object may be a form or a container of one.'],
			[self::possible(FormCloneReachEdges::class), 25, self::mayHold()],
			[self::possible(FormCloneReachEdges::class), 31, self::mayHold()],
			[self::possible(FormCloneReachEdges::class), 39, self::mayHold()],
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

	public function testAComponentPassedByAnUnknownParameterNameIsNoClone(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/FormCloneUnknownNamedArgument.php'], []);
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
			'A component-model container clones its attached children, and %s is attached on every path by the constructor of the final %s, and no analysed code may remove it; assumes code outside the analysed files, reflection and eval() neither remove it nor create the object without its constructor.',
			UiForm::class,
			implode(' or ', $classes),
		);
	}

	private static function removedAt(string $site, int $more = 0): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached on every path by the constructor of the final %s, but the code in %s%s may remove it.',
			UiForm::class,
			Holding::class,
			self::fixture($site),
			$more > 0 ? sprintf(' (and %d more)', $more) : '',
		);
	}

	private static function fixture(string $site): string
	{
		return __DIR__ . '/Fixtures/Rule/Typed/' . $site;
	}

	private static function onlyFormsUnder(string ...$names): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached to it here on every path: every component it may hold under %s is a form (what its factory creates and the analysed code adds there); assumes code outside the analysed files adds nothing there.',
			UiForm::class,
			implode(' and ', array_map(static fn (string $name): string => "'" . $name . "'", $names)),
		);
	}

	private static function mayHold(): string
	{
		return 'A component-model container clones its attached children, and a form may be one of them.';
	}

}
