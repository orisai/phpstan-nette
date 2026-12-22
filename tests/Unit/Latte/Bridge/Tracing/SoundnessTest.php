<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\CallableValuesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\CatchesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ConditionsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\DeepCarriersControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FinallyControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FirstClassCallableControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FirstClassCallablePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\GeneratorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\GotoControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\KeptCallablePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\LateBindingBaseControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\LateBindingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\MagicControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\PropertyHooksControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ReassignedReceiverControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\RebindingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ReferencesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ScopeReachControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ScopeTypingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ScopeTypingRow;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\SharedVariablesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\StatementOrderControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Suit;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\TemplatePathsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\TypedLocalsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\TypingControl;
use function realpath;
use function sort;

/**
 * The render contexts of renderers using each construct the tracing core reads: every context, its variables, the late
 * ones and what opens it.
 */
final class SoundnessTest extends PHPStanTestCase
{

	use DescribesRenderContexts;
	use VersionGroupGate;

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAFirstClassCallableRunsWhereItIsInvokedOrHandedOver(): void
	{
		self::assertSame([
			"action 'edit' of " . FirstClassCallablePresenter::class . ' : item',
		], $this->described(FirstClassCallablePresenter::class));
		self::assertSame([
			FirstClassCallableControl::class . '::renderEvent() Soundness/t.latte: filled (maybe)',
			FirstClassCallableControl::class . '::renderInvoked() Soundness/t.latte: assigned',
			FirstClassCallableControl::class . '::renderLater() Soundness/t.latte: ; late: late',
		], $this->described(FirstClassCallableControl::class));
	}

	/**
	 * A template path held by a local is the value the writes reaching the render give it.
	 */
	public function testATemplatePathIsTheValueReachingTheRender(): void
	{
		$class = TemplatePathsControl::class;
		self::assertSame([
			$class . '::renderAppended() : ',
			$class . '::renderAssigned() Soundness/t.latte: ',
			$class . '::renderChecked() Soundness/t.latte: ',
			$class . '::renderClosureLocal() Soundness/t.latte: ',
			$class . '::renderExtracted() : ',
			$class . '::renderLastPart() : ',
			$class . '::renderLooped() : ',
			$class . '::renderPassedByReference() : ',
			$class . '::renderPassedByValue() Soundness/t.latte: ',
			$class . '::renderPassedToAnUnknownCallee() : ',
		], $this->described($class));
	}

	/**
	 * A statement's assignments, renders and set files are read where they run, in the statement's own order or as the
	 * core splits it.
	 */
	public function testAStatementsEffectsAreReadWhereTheyRun(): void
	{
		$class = StatementOrderControl::class;
		self::assertSame([
			$class . '::renderAssignedEarlier() Soundness/t.latte: early',
			$class . '::renderAssignedLater() Soundness/t.latte: ; late: late',
			$class . '::renderFileSetDeeperEarlier() Soundness/t.latte: ',
			$class . '::renderFileSetEarlier() Soundness/t.latte: ',
			$class . '::renderFileSetInASplitStatement() Soundness/t.latte: ',
			$class . '::renderFileSetLater() : ',
			$class . '::renderFileSetMaybe() : ',
			$class . '::renderThroughALocal() Soundness/t.latte: local',
		], $this->described($class));
	}

	/**
	 * The condition of an elseif, a later match arm or case runs only when no earlier one matched; the first runs on
	 * every path.
	 */
	public function testALaterConditionRunsOnlyWhenTheEarlierOnesDidNotMatch(): void
	{
		self::assertSame([
			ConditionsControl::class . '::renderElseif() Soundness/t.latte: first, inElseif (maybe), inIf (maybe), second (maybe)',
			ConditionsControl::class . '::renderMatch() Soundness/t.latte: second (maybe)',
			ConditionsControl::class . '::renderSwitch() Soundness/t.latte: second (maybe)',
		], $this->described(ConditionsControl::class));
	}

	/**
	 * A generator runs where its value is iterated, a yield being where it may stop; one whose value is kept opens what
	 * it is handed.
	 */
	public function testAGeneratorRunsWhereItIsIterated(): void
	{
		self::assertSame([
			"action 'iterated' of " . GeneratorPresenter::class
				. ' : afterLoop, afterYield (maybe), beforeYield, fromGenerator (maybe), row (maybe)',
			"action 'kept' of " . GeneratorPresenter::class . ' : fromGenerator (maybe), kept; open: '
				. 'filter:renderer in unread call, function:renderer in unread call, tag:renderer in unread call, '
				. 'variable:renderer in unread call',
		], $this->described(GeneratorPresenter::class));
	}

	/**
	 * A by-reference local is one variable under two names, a by-reference parameter writes the caller's local, a
	 * property reference lets writes out of sight.
	 */
	public function testReferencesAreFollowed(): void
	{
		self::assertSame([
			ReferencesControl::class . '::renderAlias() Soundness/t.latte: aliased',
			ReferencesControl::class . '::renderOut() Soundness/t.latte: out',
			ReferencesControl::class . '::renderPropertyReference() Soundness/t.latte: ; open: filter:stored, '
				. 'function:stored, tag:stored, variable:stored',
		], $this->described(ReferencesControl::class));
	}

	/**
	 * Values are typed as PHPStan's scope types them, by-reference parameters with their out type, an unknown method's
	 * arguments by value.
	 *
	 * @requires PHP >= 8.1
	 */
	public function testAssignedValuesAreTypedByTheScope(): void
	{
		$types = $this->types(TypingControl::class);
		$render = TypingControl::class . '::render() ';
		self::assertSame([
			$render . "constant: 'suit'",
			$render . 'enum: ' . Suit::class . '::Hearts',
			$render . 'matches: array{}|array{non-empty-string}',
			$render . 'out: int',
			$render . 'read: 1',
			TypingControl::class . '::renderUnresolved() value: 1',
		], $types);
	}

	/**
	 * What reaches the scope other than by name opens what the locals hold; clones, destructured literals and unbound
	 * arguments keep what they hold.
	 */
	public function testWhatReachesTheScopeOpensAndCopiesKeepWhatTheyHold(): void
	{
		$open = static fn (string $reason): string => '; open: filter:' . $reason . ', function:' . $reason
			. ', tag:' . $reason . ', variable:' . $reason;
		$class = ScopeReachControl::class;
		self::assertSame([
			$class . '::renderClone() Soundness/t.latte: cloned',
			$class . '::renderCompact() Soundness/t.latte: ' . $open('stored'),
			$class . '::renderDestructured() Soundness/t.latte: destructured (maybe)',
			$class . '::renderEval() Soundness/t.latte: ' . $open('include'),
			$class . '::renderExtraArgument() Soundness/t.latte: ' . $open('unread call'),
			$class . '::renderExtract() Soundness/t.latte: ' . $open('stored'),
			$class . '::renderInclude() Soundness/t.latte: ' . $open('include'),
			$class . '::renderPlain() Soundness/t.latte: ',
			$class . '::renderVariableVariable() Soundness/t.latte: ' . $open('stored'),
		], $this->described(ScopeReachControl::class));
	}

	/**
	 * A template held however deep in arrays or choices opens where it is stored or handed to an unread call.
	 */
	public function testADeeplyNestedTemplateOpensWhereItLeavesTheTrace(): void
	{
		$open = static fn (string $reason): string => '; open: filter:' . $reason . ', function:' . $reason
			. ', tag:' . $reason . ', variable:' . $reason;
		$class = DeepCarriersControl::class;
		self::assertSame([
			$class . '::renderHandedDeep() Soundness/t.latte: ' . $open('unread call'),
			$class . '::renderStoredDeep() Soundness/t.latte: ' . $open('stored'),
			$class . '::renderStoredShallow() Soundness/t.latte: ' . $open('stored'),
		], $this->described($class));
	}

	/**
	 * A body jumping to a label is not read: a helper is an unread call handed the renderer, a render method renders
	 * nothing seen.
	 */
	public function testABodyWithGotoIsNotRead(): void
	{
		self::assertSame([
			GotoControl::class . '::renderHelper() Soundness/t.latte: ; open: filter:renderer in unread call, '
				. 'function:renderer in unread call, tag:renderer in unread call, variable:renderer in unread call',
		], $this->described(GotoControl::class));
	}

	/**
	 * A throw no catch of its try matches reaches the outer catch, and what the inner try assigns after it is only
	 * possible.
	 */
	public function testAnUncaughtThrowKeepsItsWayOut(): void
	{
		self::assertSame([
			CatchesControl::class . '::render() Soundness/t.latte: afterInner (maybe), inner (maybe), outer (maybe)',
		], $this->described(CatchesControl::class));
	}

	/** A closure whose $this is bound to another object does not run with the renderer as $this. */
	public function testAReboundClosureIsNotRunOnTheLexicalThis(): void
	{
		self::assertSame([
			RebindingControl::class . '::renderBoundToAnother() Soundness/t.latte: ',
			RebindingControl::class . '::renderScoped() Soundness/t.latte: ',
		], $this->described(RebindingControl::class));
	}

	/**
	 * A method PHP calls by itself on a kept object runs: a string conversion runs __toString(); keeping the object
	 * runs nothing.
	 */
	public function testAMagicMethodRunsWherePhpCallsIt(): void
	{
		self::assertSame([
			MagicControl::class . '::renderConverted() Soundness/t.latte: stringified',
			MagicControl::class . '::renderKept() Soundness/t.latte: ',
		], $this->described(MagicControl::class));
	}

	/**
	 * Callables unread code keeps run as arms and keep what they captured by value in sight; a by-reference capture or
	 * an unread body still opens.
	 */
	public function testACallableUnreadCodeKeepsOpensOnlyWhatItsBodyCannotShow(): void
	{
		$open = static fn (string $reasons): string => '; open: ' . $reasons;
		self::assertSame([
			"action 'default' of " . KeptCallablePresenter::class . ' : shown',
			"action 'reference' of " . KeptCallablePresenter::class . ' : shown'
				. $open('filter:stored, function:stored, tag:stored, variable:stored'),
			"action 'unreadable' of " . KeptCallablePresenter::class . ' : shown' . $open(
				'filter:stored, filter:unread call, function:stored, function:unread call, tag:stored, tag:unread call, '
				. 'variable:stored, variable:unread call',
			),
		], $this->described(KeptCallablePresenter::class));
	}

	/** A finally block runs on the return leaving the try: what it assigns is certain, what follows the try is not. */
	public function testAFinallyBlockRunsOnEveryWayOut(): void
	{
		self::assertSame([
			FinallyControl::class . '::render() Soundness/t.latte: afterTry (maybe), finally',
		], $this->described(FinallyControl::class));
	}

	/**
	 * A callable value runs where it is invoked: certainly when it can be no other one, as a skippable arm otherwise.
	 */
	public function testACallableValueRunsWhereItIsInvoked(): void
	{
		self::assertSame([
			CallableValuesControl::class . '::renderCallUserFunc() Soundness/t.latte: filled, filledWith, mapped (maybe)',
			CallableValuesControl::class . '::renderKeptForLater() Soundness/t.latte: atShutdown (maybe)',
			CallableValuesControl::class . '::renderLocal() Soundness/t.latte: arrow, closure, immediately, invoked',
			CallableValuesControl::class . '::renderReplaced() Soundness/t.latte: first (maybe), second (maybe)',
		], $this->described(CallableValuesControl::class));
	}

	/**
	 * A hooked property runs its hook where it is written or read; reading a property with a set hook only assigns nothing.
	 *
	 * @requires PHP >= 8.4
	 */
	public function testAClosureFillsTheTemplateAVariableItSharesHolds(): void
	{
		self::assertSame([
			SharedVariablesControl::class . '::renderPaired() Soundness/t.latte: paired (maybe)',
			SharedVariablesControl::class . '::renderTwice() Soundness/t.latte: twice (maybe)',
		], $this->described(SharedVariablesControl::class));
	}

	public function testAPropertyHookRunsWhereThePropertyIsAccessed(): void
	{
		self::assertSame([
			PropertyHooksControl::class . '::renderGet() Soundness/t.latte: fromHook',
			PropertyHooksControl::class . '::renderRead() Soundness/t.latte: ',
			PropertyHooksControl::class . '::renderSet() Soundness/t.latte: counted',
		], $this->described(PropertyHooksControl::class));
	}

	/**
	 * Values are typed at their statement: conditional return types for the arguments, reassigned parameters, inline
	 * var tags for their statement only.
	 */
	public function testValuesAreTypedAtTheirStatementByTheScope(): void
	{
		$control = ScopeTypingControl::class;
		$row = ScopeTypingRow::class;
		self::assertSame([
			$control . '::renderConditionalReturn() address: string|false',
			$control . '::renderInlineVar() any: ' . $row,
			$control . '::renderInlineVar() first: ' . $row . '|null',
			$control . '::renderReassignedParameter() row: ' . $row,
		], $this->types($control));
	}

	/**
	 * An inherited body is typed for the class declaring it, not the traced subclass, so static:: is the declaring
	 * class's method (a known limitation).
	 */
	public function testAnInheritedBodyIsTypedForTheClassDeclaringIt(): void
	{
		self::assertSame(
			[LateBindingBaseControl::class . '::render() label: string|null'],
			$this->types(LateBindingControl::class),
		);
	}

	/** A parameter the body reassigns is no receiver of its declared class. */
	public function testAReassignedParameterIsNoReceiverOfItsDeclaredClass(): void
	{
		self::assertSame([
			ReassignedReceiverControl::class . '::render() Soundness/t.latte: ; open: filter:unread call, '
				. 'function:unread call, tag:unread call, variable:unread call',
		], $this->described(ReassignedReceiverControl::class));
	}

	/**
	 * A receiver held by a local has the classes of every value that may reach the call: an inline `@var` types it only
	 * after its statement, a catch and extract() bind it too.
	 */
	public function testAReceiverIsTypedByWhatMayReachTheCall(): void
	{
		self::assertSame([], $this->described(TypedLocalsControl::class));
	}

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	private function types(string $class): array
	{
		$root = realpath(__DIR__ . '/../Fixtures/Soundness');
		self::assertNotFalse($root);
		$types = [];
		foreach ($this->walk($root)->factsFor($class)->getRenderContexts() as $context) {
			foreach ($context->getVariables() as $name => $variable) {
				$types[] = $context->getLabel() . ' ' . $name . ': ' . $variable['type'];
			}
		}

		sort($types);

		return $types;
	}

}
