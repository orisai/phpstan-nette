<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Component\Access\AccessWording;
use OriPhpstan\Nette\Component\Access\OutsideActionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function sprintf;
use function strpos;

/**
 * What code around a component does with what is inside it, the same in a closed and in an open project.
 *
 * @extends RuleTestCase<OutsideActionRule>
 */
abstract class OutsideActionCase extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\App\\';

	private const UNFOLLOWED = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\Unfollowed\\';

	private const REACH = 'Reach the component under a constant name.';

	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(OutsideActionRule::class);
	}

	/**
	 * @param list<array{int, string, string, string}> $expected each a line, what is done, the class it is done to and
	 *     the tag allowing it
	 */
	private function analyseClass(string $class, array $expected, string $end = ', which does not allow it.'): void
	{
		$errors = [];
		foreach ($expected as [$line, $done, $scope, $tag]) {
			$errors[] = [
				self::NS . $class . ' ' . sprintf($done, self::NS . $scope) . (strpos($done, ' hands ') === false
					&& strpos($done, 'hands ') !== 0 ? $end : ''),
				$line,
				sprintf(
					'Add a method to %s, or allow it there by @orisai-nette-component-scope %s.' . AccessWording::SETTING,
					self::NS . $scope,
					$tag,
				),
			];
		}

		$this->analyse([self::file($class)], $errors);
	}

	private static function file(string $class): string
	{
		return dirname(__DIR__, 3) . '/Doubles/Component/Access/App/' . $class . '.php';
	}

	public function testTheParentOfAClosedComponent(): void
	{
		$this->analyseClass('ClosedPresenter', [
			[18, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
			[19, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[20, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[21, "adds a component to 'form' of %s", 'OrderControl', 'parent add form'],
			[22, "removes 'form-note' from %s", 'OrderControl', 'parent remove form-note'],
			[23, "removes 'form-note' from %s", 'OrderControl', 'parent remove form-note'],
			[24, "calls setDisabled() on 'form-note' of %s", 'OrderControl', 'parent change form-note'],
			[25, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
			[26, "calls setDefaultValue() on 'form-note' of %s", 'OrderControl', 'parent write form-note'],
			[26, "calls setRequired() on 'form-note' of %s", 'OrderControl', 'parent change form-note'],
			[27, "calls getValues() on 'form' of %s", 'OrderControl', 'parent read form'],
			[28, "handles onSuccess of 'form' of %s", 'OrderControl', 'parent handle form'],
			[31, "calls getControl() on 'form-note' of %s", 'OrderControl', 'parent read form-note'],
			[32, "reads 'form' of %s", 'OrderControl', 'parent read form'],
			[40, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
			[41, "reads 'form' of %s", 'OrderControl', 'parent read form'],
			[43, "calls setValues() on 'form' of %s", 'OrderControl', 'parent write form'],
			[44, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
			[45, "reads 'items' of %s", 'OrderControl', 'parent read items'],
			[46, "reads 'items' of %s", 'OrderControl', 'parent read items'],
		]);
	}

	public function testAComponentOfAComputedNameIsOfTheScopeACheckProves(): void
	{
		$this->analyseClass('ComputedNamePresenter', [
			[17, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[20, 'adds a component to %s', 'OrderControl', 'parent add'],
			[28, "adds 'form-extra' to %s", 'TaggedControl', 'parent add form-extra'],
			[48, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
		]);
	}

	/**
	 * @param array<int, string> $expected line => what is done
	 */
	private function analyseUnfollowed(string $class, array $expected, string $reach = self::REACH): void
	{
		$errors = [];
		foreach ($expected as $line => $done) {
			$errors[] = [
				self::UNFOLLOWED . $done . ', which the analysis does not follow.',
				$line,
				'Reads of what it adds are judged as if it was not added. ' . $reach,
			];
		}

		$this->analyse([dirname(__DIR__, 3) . '/Doubles/Component/Access/Unfollowed/' . $class . '.php'], $errors);
	}

	public function testAnAddToEachComponentOfALoop(): void
	{
		$each = 'LoopingControl adds to each component of ' . self::UNFOLLOWED . 'LoopingControl';
		$this->analyseUnfollowed(
			'LoopingControl',
			[18 => $each, 21 => $each],
			'Loop over their names written in an array.',
		);
	}

	public function testAnAddToAComponentOfANameThatIsNotConstant(): void
	{
		$named = 'NamedControl adds to a component of a name that is not constant';
		$this->analyseUnfollowed('NamedControl', [
			23 => $named,
			24 => $named,
			36 => $named,
			43 => $named,
			65 => $named,
			74 => $named,
			137 => $named,
		]);
		$this->analyseUnfollowed('NamedForm', [
			16 => 'NamedForm adds to a component of a name that is not constant',
		]);
	}

	public function testCodeOfTheClassIsFree(): void
	{
		$this->analyseClass('OrderControl', []);
		$this->analyseClass('OrderForm', []);
	}

	public function testTheCreatorIsTheParentUntilTheComponentIsAttached(): void
	{
		$this->analyseClass('CreatorPresenter', [
			[21, 'calls setDefaults() on %s', 'OrderForm', 'parent write'],
			[22, 'calls getValues() on %s', 'OrderForm', 'parent read'],
			[29, 'calls setDefaults() on %s', 'OrderForm', 'parent write'],
			[30, "calls setDisabled() on 'note' of %s", 'OrderForm', 'parent change note'],
			[31, "adds 'extra' to %s", 'OrderForm', 'parent add extra'],
			[34, 'handles onSuccess of %s', 'OrderForm', 'parent handle'],
			[46, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
		]);
	}

	public function testATagOpensWhatItNamesAndStopsAtAnotherScope(): void
	{
		$this->analyseClass('TaggedPresenter', [
			[17, "adds 'form-list' to %s", 'TaggedControl', 'parent add form-list'],
			[18, "calls getValues() on 'form' of %s", 'TaggedControl', 'parent read form'],
			[20, "calls setDefaults() on 'form' of %s", 'ItemsControl', 'anyone write form'],
			[32, "calls setDefaults() on 'form' of %s", 'ItemsControl', 'anyone write form'],
		]);
	}

	public function testOnlyAnyoneIsAllowedToReadASibling(): void
	{
		$this->analyseClass('SiblingControl', [
			[16, "reads 'tagged' of %s", 'TaggedPresenter', 'anyone read tagged'],
		]);
	}

	public function testAComponentThatMayBeMissingIsJudgedWhereItIsThere(): void
	{
		$this->analyseClass('NullablePresenter', [
			[16, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
			[19, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[
				20,
				'hands %s to ' . self::NS . "FormFiller::fillDeep(), which calls setDefaults() on 'form' of "
					. self::NS . 'OrderControl, but ' . self::NS . 'OrderControl does not allow it.',
				'OrderControl',
				'parent write form',
			],
		]);
		$write = "calls setDefaults() on 'form' of %s";
		$this->analyseClass('ParentReadingControl', [
			[14, $write, 'OrderControl', 'anyone write form'],
			[18, $write, 'OpenControl', 'anyone write form'],
		]);
	}

	public function testTheParentAloneIsAllowedWhatTheTagAllowsToTheParent(): void
	{
		$this->analyseClass('SharingControl', []);
		$this->analyseClass('SharingPresenter', [
			[12, "calls setDefaults() on 'form' of %s", 'OpenControl', 'anyone write form'],
		]);
	}

	public function testACallableActsForTheClassWritingItWhoeverRunsIt(): void
	{
		$expected = [[16, "adds 'form-extra' to %s", 'CalledControl', 'parent add form-extra']];
		foreach ([17, 21, 23, 29, 36, 39, 46] as $line) {
			$expected[] = [$line, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'];
		}

		$this->analyseClass('CallablePresenter', $expected);
	}

	public function testABoundClosureActsForTheClassItIsBoundTo(): void
	{
		$errors = [];
		foreach ([14, 17] as $line) {
			$errors[] = [
				self::NS . "OrderControl calls setDefaults() on 'form' of " . self::NS
					. 'ItemsControl, which does not allow it.',
				$line,
				'Add a method to ' . self::NS
					. 'ItemsControl, or allow it there by @orisai-nette-component-scope parent write form.'
					. AccessWording::SETTING,
			];
		}

		$this->analyse([self::file('BindingPresenter')], $errors);
	}

	public function testAComponentACallableTakesIsJudgedByItsClass(): void
	{
		$handled = 'handles %s of %%s';
		$this->analyseClass('TakingPresenter', [
			[22, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[25, "calls getValues() on 'form' of %s", 'OrderControl', 'parent read form'],
			[28, "calls setDefaults() on 'form' of %s", 'TaggedControl', 'anyone write form'],
			[29, "calls setDisabled() on 'form-extra' of %s", 'TaggedControl', 'anyone change form-extra'],
			[31, "adds 'form-captured' to %s", 'TaggedControl', 'anyone add form-captured'],
			[39, sprintf($handled, 'onSuccess'), 'OrderForm', 'parent handle'],
			[47, "adds 'form-extra' to %s", 'OrderControl', 'anyone add form-extra'],
			[52, sprintf($handled, 'onValidate'), 'OrderForm', 'parent handle'],
			[53, sprintf($handled, 'onError'), 'OrderForm', 'parent handle'],
			[60, sprintf($handled, 'onRender'), 'OrderForm', 'parent handle'],
			[61, sprintf($handled, 'onSuccess'), 'OrderForm', 'parent handle'],
			[64, "adds 'save' to %s", 'OrderForm', 'parent add save'],
			[64, "handles onClick of 'save' of %s", 'OrderForm', 'parent handle save'],
			[69, "adds 'form-extra' to %s", 'ItemsControl', 'anyone add form-extra'],
			[72, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[74, "adds 'extra' to %s", 'OrderForm', 'parent add extra'],
			[83, sprintf($handled, 'onSuccess'), 'OrderForm', 'parent handle'],
		]);
	}

	public function testAComponentAMethodUsedAsACallableTakesIsJudgedByItsClass(): void
	{
		$this->analyseClass('TakingMethodPresenter', [
			[18, 'handles onSuccess of %s', 'OrderForm', 'parent handle'],
			[19, 'handles onSuccess of %s', 'OrderForm', 'parent handle'],
			[
				20,
				'hands %s to ' . self::NS . "TakingMethodPresenter::called(), which adds 'form-extra' to "
					. self::NS . 'OrderControl, but ' . self::NS . 'OrderControl does not allow it.',
				'OrderControl',
				'parent add form-extra',
			],
			[28, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[38, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
			[43, "adds 'form-extra' to %s", 'OrderControl', 'parent add form-extra'],
		]);
	}

	public function testAFunctionOfTheNamespaceActsForTheCodeCallingIt(): void
	{
		require_once dirname(__DIR__, 3) . '/Doubles/Component/Access/App/filling.php';
		$this->analyseClass('CallingFunctionPresenter', [
			[
				12,
				"hands 'form' of %s to " . self::NS . 'fillWithNote(), which calls setDefaults() on it, but '
					. self::NS . 'OrderControl does not allow it.',
				'OrderControl',
				'parent write form',
			],
		]);
	}

	public function testAHelperActsForTheCodeHandingTheComponentOver(): void
	{
		$form = "hands 'form' of %s to ";
		$filler = self::NS . 'FormFiller::';
		$order = self::NS . 'OrderControl';
		$not = ", but $order does not allow it.";
		$opaque = 'parent add|remove|change form';
		$this->analyseClass('FormFiller', []);
		$this->analyseClass('HandingPresenter', [
			[13, $form . $filler . 'fill(), which calls setDefaults() on it' . $not, 'OrderControl', 'parent write form'],
			[
				14,
				"hands %s to {$filler}fillDeep(), which calls setDefaults() on 'form' of $order$not",
				'OrderControl',
				'parent write form',
			],
			[
				15,
				$form . $filler . "look(), but $order does not allow reading it.",
				'OrderControl',
				'parent read form',
			],
			[
				16,
				$form . $filler . 'keep(), whose use of it the analysis does not read.',
				'OrderControl',
				$opaque,
			],
			[17, $form . 'a call the analysis does not read.', 'OrderControl', $opaque],
			[
				19,
				$form . $filler . "disable(), which calls setDisabled() on 'form-note' of $order$not",
				'OrderControl',
				'parent change form-note',
			],
			[
				21,
				"hands %s to {$filler}fill(), which calls setDefaults() on it, but " . self::NS . 'OrderForm does not allow it.',
				'OrderForm',
				'parent write',
			],
			[
				22,
				$form . self::NS . "HandingPresenter::own(), but $order does not allow reading it.",
				'OrderControl',
				'parent read form',
			],
			[23, $form . $filler . 'retry(), which calls setDefaults() on it' . $not, 'OrderControl', 'parent write form'],
			[27, $form . $filler . 'fillLater(), which calls setDefaults() on it' . $not, 'OrderControl', 'parent write form'],
		]);
	}

	public function testWhatAGenericClassAddsTheCodeHoldingItMayRemove(): void
	{
		$this->analyseClass('ProtectedForm', []);
		$this->analyseClass('UnprotectedForm', []);
		$this->analyseClass('UnprotectedControl', []);
	}

	public function testWhatAGetterOfAComponentGivesStaysAPartOfIt(): void
	{
		$this->analyseClass('GivingControl', []);
		$write = "calls setDefaults() on 'form' of %s";
		$this->analyseClass('GettingPresenter', [
			[13, "adds 'form-extra' to %s", 'GivingControl', 'parent add form-extra'],
			[15, "calls setDisabled() on 'form-note' of %s", 'GivingControl', 'parent change form-note'],
			[16, $write, 'GivingControl', 'parent write form'],
			[17, "calls getValues() on 'form' of %s", 'GivingControl', 'parent read form'],
			[
				18,
				"hands 'form' of %s to " . self::NS . 'FormFiller::fill(), which calls setDefaults() on it, but '
					. self::NS . 'GivingControl does not allow it.',
				'GivingControl',
				'parent write form',
			],
			[21, $write, 'ItemsControl', 'anyone write form'],
			[22, 'calls setDefaults() on a component inside %s', 'GivingControl', 'parent write'],
			[25, 'calls setDefaults() on a component inside %s', 'GivingControl', 'parent write'],
			[34, $write, 'GivingControl', 'parent write form'],
			[36, $write, 'GivingControl', 'parent write form'],
			[37, $write, 'GivingControl', 'parent write form'],
			[41, $write, 'GivingControl', 'parent write form'],
			[42, $write, 'GivingControl', 'parent write form'],
		]);
		$this->analyseClass('GettingSiblingControl', [
			[16, $write, 'GivingControl', 'anyone write form'],
			[18, $write, 'GivingControl', 'anyone write form'],
		]);
	}

	public function testAComponentHandingItsOwnToACallableItWasGiven(): void
	{
		$handed = "hands '%s' of %%s to a callable, whose use of it the analysis does not read.";
		$expected = [];
		foreach ([28 => 'form', 30 => 'form-note', 37 => 'form', 38 => 'form', 39 => 'form'] as $line => $path) {
			$expected[] = [
				$line,
				sprintf($handed, $path),
				'CallingControl',
				'parent add|remove|change ' . $path,
			];
		}

		$this->analyseClass('CallingControl', $expected);
	}

	public function testASubclassRemovingOrChangingWhatItInherits(): void
	{
		$end = ', which its parent class ' . self::NS . 'OrderControl defines.';
		$this->analyseClass('SmallOrderControl', [
			[10, "calls setDisabled() on 'form-note'", 'OrderControl', 'subclass change form-note'],
			[11, "removes 'form-note'", 'OrderControl', 'subclass remove form-note'],
		], $end);
		$this->analyseClass('OverridingOrderControl', [
			[14, "calls setRequired() on 'form-note'", 'OrderControl', 'subclass change form-note'],
			[15, "removes 'form-note'", 'OrderControl', 'subclass remove form-note'],
		], $end);
		$this->analyseClass('AllowedOrderControl', []);
	}

	public function testAnActionOneOfTheClassesForbids(): void
	{
		$this->analyseClass('UnionPresenter', [
			[13, "calls setDefaults() on 'form' of %s", 'OrderControl', 'parent write form'],
		]);
	}

	public function testAnAnonymousClassIsAScopeOnlyAsTheClassItExtends(): void
	{
		$errors = $this->gatherAnalyserErrors(
			[dirname(__DIR__, 3) . '/Doubles/Component/Access/App/AnonymousPresenter.php'],
		);
		self::assertCount(1, $errors);
		self::assertSame(29, $errors[0]->getLine());
		self::assertStringContainsString(
			"adds 'order' to " . self::NS . 'OrderControl@anonymous',
			$errors[0]->getMessage(),
		);
		self::assertSame(
			'Add a method to ' . self::NS . 'OrderControl, or allow it there by'
				. ' @orisai-nette-component-scope parent add order.' . AccessWording::SETTING,
			$errors[0]->getTip(),
		);
	}

	public function testCodeOutsideAClass(): void
	{
		require_once dirname(__DIR__, 3) . '/Doubles/Component/Access/functions.php';
		$form = self::NS . 'OrderForm';
		$tip = "Add a method to $form, or allow it there by @orisai-nette-component-scope parent write."
			. AccessWording::SETTING;
		$this->analyse([dirname(__DIR__, 3) . '/Doubles/Component/Access/script.php'], [
			["The script script.php calls setDefaults() on $form, which does not allow it.", 6, $tip],
			["The script script.php calls setDefaults() on $form, which does not allow it.", 9, $tip],
			[
				"The script script.php hands $form to fillOrder(), which calls setDefaults() on it, but $form does not allow it.",
				11,
				$tip,
			],
		]);
	}

}
