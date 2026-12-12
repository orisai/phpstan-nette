<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\CallableValuesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\CatchesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ConditionsControl;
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
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\StatementOrderControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Suit;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\TypingControl;
use function realpath;
use function sort;

// The render contexts of renderers using each construct the tracing core reads: every context, its variables, the
// variables assigned after it (late) and what opens it.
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

	// A statement's assignments, renders and set files are read where they run (PositionEffects for a statement the
	// core splits, the statement's own order otherwise), as in the separate statements: a variable set before the render
	// is in its context (renderAssignedEarlier, was missing: wrong) and one set after is late (renderAssignedLater, was
	// neither); a template through a local is the own one (renderThroughALocal, was open); a file set before the render
	// is rendered (renderFileSetEarlier, renderFileSetDeeperEarlier, renderFileSetInASplitStatement, was unknown), one
	// set after is not (renderFileSetLater), one set in a part that may not run is unknown (renderFileSetMaybe).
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

	// The condition of an elseif, a later match arm or a later case runs only when no earlier one matched; the first
	// condition runs on every path.
	public function testALaterConditionRunsOnlyWhenTheEarlierOnesDidNotMatch(): void
	{
		self::assertSame([
			ConditionsControl::class . '::renderElseif() Soundness/t.latte: first, inElseif (maybe), inIf (maybe), second (maybe)',
			ConditionsControl::class . '::renderMatch() Soundness/t.latte: second (maybe)',
			ConditionsControl::class . '::renderSwitch() Soundness/t.latte: second (maybe)',
		], $this->described(ConditionsControl::class));
	}

	// A generator runs where its value is iterated, a statement holding a yield being where it may stop; one whose
	// value is kept runs later, if at all, so what it is handed opens.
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

	// A local bound by reference is one variable with the other name, a by-reference parameter leaves in the caller's
	// local what the body left in it, and a reference to a property lets what is assigned through it out of sight.
	public function testReferencesAreFollowed(): void
	{
		self::assertSame([
			ReferencesControl::class . '::renderAlias() Soundness/t.latte: aliased',
			ReferencesControl::class . '::renderOut() Soundness/t.latte: out',
			ReferencesControl::class . '::renderPropertyReference() Soundness/t.latte: ; open: filter:stored, '
				. 'function:stored, tag:stored, variable:stored',
		], $this->described(ReferencesControl::class));
	}

	// Values are typed as PHPStan's scope types them: an enum case as the case, a constant as its value, a local a
	// by-reference parameter writes with the parameter's out type, one passed by value keeps its type, and one handed
	// to a method PHPStan cannot find on the receiver keeps its type too, as PHPStan does not take an unknown method's
	// parameters by reference.

	/**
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

	// What reaches the body's scope by other means than a name opens what the locals (and for an include or eval
	// `$this`) hold; a clone of an object the trace keeps holds what it held, a destructured literal's items reach every
	// variable it assigns, an argument no parameter binds is handed over as unbound; a plain render stays closed.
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

	// A body jumping to a label is not read: a helper is an unread call handed the renderer, a render method renders
	// nothing the trace sees.
	public function testABodyWithGotoIsNotRead(): void
	{
		self::assertSame([
			GotoControl::class . '::renderHelper() Soundness/t.latte: ; open: filter:renderer in unread call, '
				. 'function:renderer in unread call, tag:renderer in unread call, variable:renderer in unread call',
		], $this->described(GotoControl::class));
	}

	// A throw no catch of its try matches leaves by a throw: the outer catch takes it, and what the inner try's code
	// after it assigns is only possible.
	public function testAnUncaughtThrowKeepsItsWayOut(): void
	{
		self::assertSame([
			CatchesControl::class . '::render() Soundness/t.latte: afterInner (maybe), inner (maybe), outer (maybe)',
		], $this->described(CatchesControl::class));
	}

	// A closure whose `$this` is bound to another object is not run with the renderer as `$this`: what it does to the
	// other object's template is not the renderer's own.
	public function testAReboundClosureIsNotRunOnTheLexicalThis(): void
	{
		self::assertSame([
			RebindingControl::class . '::renderBoundToAnother() Soundness/t.latte: ',
			RebindingControl::class . '::renderScoped() Soundness/t.latte: ',
		], $this->described(RebindingControl::class));
	}

	// A method PHP calls by itself on an object the trace keeps runs: a string conversion runs __toString(); keeping
	// the object runs nothing.
	public function testAMagicMethodRunsWherePhpCallsIt(): void
	{
		self::assertSame([
			MagicControl::class . '::renderConverted() Soundness/t.latte: stringified',
			MagicControl::class . '::renderKept() Soundness/t.latte: ',
		], $this->described(MagicControl::class));
	}

	// A grid factory handing the presenter to a first-party static helper called through the grid's class
	// (`$grid::addSignalAction($parent, $grid, …)`), which hands vendor setters, read by the trace, closures capturing
	// the presenter by value and invoking a captured callable; the setters store them where the trace does not follow
	// them: each runs as an arm, and what it captured by value stays in sight, so nothing opens. A closure capturing
	// the template by reference, and a callable whose body is not read, kept by unread code still open it.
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

	// A finally block runs on the return leaving the try: what it assigns is certain, what follows the try is not.
	public function testAFinallyBlockRunsOnEveryWayOut(): void
	{
		self::assertSame([
			FinallyControl::class . '::render() Soundness/t.latte: afterTry (maybe), finally',
		], $this->described(FinallyControl::class));
	}

	// A callable that is not a closure written as an argument runs where it is invoked: certainly when it can be no other
	// one, as an arm the path may skip otherwise; unread code keeping a closure it can only invoke leaves what the
	// closure captured by value as the arm leaves it.
	public function testACallableValueRunsWhereItIsInvoked(): void
	{
		self::assertSame([
			CallableValuesControl::class . '::renderCallUserFunc() Soundness/t.latte: filled, filledWith, mapped (maybe)',
			CallableValuesControl::class . '::renderKeptForLater() Soundness/t.latte: atShutdown (maybe)',
			CallableValuesControl::class . '::renderLocal() Soundness/t.latte: arrow, closure, immediately, invoked',
			CallableValuesControl::class . '::renderReplaced() Soundness/t.latte: first (maybe), second (maybe)',
		], $this->described(CallableValuesControl::class));
	}

	// A hooked property runs its hook where it is written or read; reading a property with a set hook only assigns
	// nothing.

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPropertyHookRunsWhereThePropertyIsAccessed(): void
	{
		self::assertSame([
			PropertyHooksControl::class . '::renderGet() Soundness/t.latte: fromHook',
			PropertyHooksControl::class . '::renderRead() Soundness/t.latte: ',
			PropertyHooksControl::class . '::renderSet() Soundness/t.latte: counted',
		], $this->described(PropertyHooksControl::class));
	}

	// The values the scope-free typer typed wrongly: a conditional return type is resolved for the arguments, a
	// reassigned parameter holds what it is assigned, an inline @var types the statement it annotates only.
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

	// An inherited body is typed for the class declaring it, not for the traced subclass: static:: is the declaring
	// class's method here (a known limitation).
	public function testAnInheritedBodyIsTypedForTheClassDeclaringIt(): void
	{
		self::assertSame(
			[LateBindingBaseControl::class . '::render() label: string|null'],
			$this->types(LateBindingControl::class),
		);
	}

	// A parameter the body reassigns is no receiver of its declared class: the call on it is not the declared class's
	// method.
	public function testAReassignedParameterIsNoReceiverOfItsDeclaredClass(): void
	{
		self::assertSame([
			ReassignedReceiverControl::class . '::render() Soundness/t.latte: ; open: filter:unread call, '
				. 'function:unread call, tag:unread call, variable:unread call',
		], $this->described(ReassignedReceiverControl::class));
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
