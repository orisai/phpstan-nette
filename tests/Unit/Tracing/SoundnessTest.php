<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\BailOuts;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\CallableValues;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Catches;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Conditions;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FinallyBlocks;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FirstClassCallables;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Generators;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Jumps;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\PropertyHooks;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Rebinding;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\References;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\ScopeReach;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\StoredCallables;

// Every construct the core reads, each method's whole result: the marks every way out of it carries, by how it leaves.
final class SoundnessTest extends PHPStanTestCase
{

	use TracesFixtures;
	use VersionGroupGate;

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAFirstClassCallableRunsWhereItIsInvokedOrHandedOver(): void
	{
		self::assertSame(['next' => 'afterCreating'], $this->trace(FirstClassCallables::class, 'createdOnly'));
		self::assertSame(
			['next' => 'afterInvoking, helper:T'],
			$this->trace(FirstClassCallables::class, 'invokedInPlace'),
		);
		self::assertSame(
			['next' => 'helper:T'],
			$this->trace(FirstClassCallables::class, 'invokedThroughALocal'),
		);
		self::assertSame(
			['next' => 'helperStatic (maybe), kept'],
			$this->trace(FirstClassCallables::class, 'handedToACall'),
		);
		self::assertSame(
			['next' => 'beforeInvoking, helper:T'],
			$this->trace(FirstClassCallables::class, 'invokedAfterItsEffectIsRead'),
		);
		self::assertSame(
			['next' => 'afterCreatingAStop'],
			$this->trace(FirstClassCallables::class, 'createdBeforeAStop'),
		);
	}

	public function testACallableValueRunsWhereItIsInvoked(): void
	{
		$class = CallableValues::class;
		self::assertSame(
			['next' => 'helper: (maybe), helper:T, opaque:unresolved:?:T, other: (maybe), other:T'],
			$this->trace($class, 'callUserFunc'),
		);
		self::assertSame(
			['next' => 'helper:, opaque:unbound:?:'],
			$this->trace($class, 'callUserFuncArrayOfAnUnreadArray'),
		);
		self::assertSame(
			['next' => 'compared (maybe), helper: (maybe), opaque:unreadable:array_map():, opaque:unreadable:usort():'],
			$this->trace($class, 'arrayMap'),
		);
		self::assertSame(['next' => 'inArrow:T, inClosure:T'], $this->trace($class, 'closureInALocal'));
		self::assertSame(
			['next' => 'first:T (maybe), second:T (maybe)'],
			$this->trace($class, 'closureInALocalWrittenTwice'),
		);
		self::assertSame(['next' => 'captured:T'], $this->trace($class, 'capturedWhereCreated'));
		self::assertSame(['next' => 'immediately:T'], $this->trace($class, 'immediatelyInvoked'));
		self::assertSame(['next' => 'invoked:T, opaque:unresolved:?:@unknown,T'], $this->trace($class, 'invokable'));
		self::assertSame(['next' => 'named:T, opaque:unresolved:?:T'], $this->trace($class, 'stringCallable'));
		self::assertSame(
			['next' => 'atShutdown:T (maybe), opaque:unreadable:register_shutdown_function():'],
			$this->trace($class, 'keptForLater'),
		);
		self::assertSame(
			['next' => 'byReference:T (maybe), escaped:T, opaque:unreadable:register_shutdown_function():T'],
			$this->trace($class, 'keptByReference'),
		);
		self::assertSame(
			[
				'next' => 'escaped:T,fn, opaque:unreadable:register_shutdown_function():T,fn, '
					. 'opaque:unresolved:?:T (maybe)',
			],
			$this->trace($class, 'keptUnreadable'),
		);
		self::assertSame(['next' => 'escaped:fn, returned:T (maybe)'], $this->trace($class, 'returned'));
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPropertyHookRunsWhereThePropertyIsAccessed(): void
	{
		$class = PropertyHooks::class;
		self::assertSame(['next' => 'set:T'], $this->trace($class, 'write'));
		self::assertSame(['next' => 'get, read:@unknown'], $this->trace($class, 'read'));
		self::assertSame(['next' => 'virtual:T'], $this->trace($class, 'virtual'));
		self::assertSame(['next' => 'childGet, parentGet'], $this->trace($class, 'parentHook'));
		self::assertSame(['next' => 'shortSet:T'], $this->trace($class, 'shortSet'));
		self::assertSame(['next' => 'promotedSet:T'], $this->trace($class, 'promoted'));
		self::assertSame(['next' => 'held:T, holderGet:T'], $this->trace($class, 'onAnObject'));
	}

	public function testALaterConditionRunsOnlyWhenTheEarlierOnesDidNotMatch(): void
	{
		$class = Conditions::class;
		self::assertSame(
			['next' => 'a (maybe), b (maybe), first, second (maybe)'],
			$this->trace($class, 'elseifCondition'),
		);
		self::assertSame(['next' => 'a'], $this->trace($class, 'elseifAfterATrueCondition'));
		self::assertSame(
			['next' => 'afterMatch, second (maybe), third (maybe)'],
			$this->trace($class, 'matchArmCondition'),
		);
		self::assertSame(['throw' => '', 'next' => 'afterMatch, one'], $this->trace($class, 'matchWithoutDefault'));
		self::assertSame(
			['next' => 'one (maybe), second (maybe), two (maybe)'],
			$this->trace($class, 'switchCaseCondition'),
		);
	}

	public function testAGeneratorRunsWhereItsValueIsIterated(): void
	{
		$class = Generators::class;
		$deferred = 'opaque:deferred:' . Generators::class . '::rows():@this,T';
		self::assertSame(
			['next' => 'afterLoop, afterYield (maybe), beforeYield:T, inLoop (maybe)'],
			$this->trace($class, 'iteratedInPlace'),
		);
		self::assertSame(['next' => 'afterCall, ' . $deferred], $this->trace($class, 'notIterated'));
		self::assertSame(['next' => $deferred], $this->trace($class, 'discarded'));
		self::assertSame(['next' => 'afterYield (maybe), beforeYield:T'], $this->trace($class, 'delegated'));
		self::assertSame(['next' => 'afterYield (maybe), beforeYield:T'], $this->trace($class, 'toArray'));
		self::assertSame(['next' => 'escaped:T'], $this->trace($class, 'closureGenerator'));
	}

	public function testReferencesAreFollowed(): void
	{
		$class = References::class;
		self::assertSame(['next' => 'out:T'], $this->trace($class, 'outParameter'));
		self::assertSame(['next' => 'inKeep:T, kept:T'], $this->trace($class, 'inAndOutParameter'));
		self::assertSame(['next' => 'alias:T, value:T'], $this->trace($class, 'alias'));
		self::assertSame(['next' => 'value:'], $this->trace($class, 'aliasBroken'));
		self::assertSame(['next' => 'escaped:T'], $this->trace($class, 'referenceToAProperty'));
		self::assertSame(['next' => 'escaped:T'], $this->trace($class, 'staticVariable'));
	}

	public function testWhatReachesTheScopeOpensAndCopiesKeepWhatTheyHold(): void
	{
		$class = ScopeReach::class;
		self::assertSame(['next' => 'exposed:@this,T'], $this->trace($class, 'included'));
		self::assertSame(['next' => 'exposed:@this,T'], $this->trace($class, 'evaluated'));
		self::assertSame(['next' => 'exposed:T'], $this->trace($class, 'extracted'));
		self::assertSame(['next' => 'exposed:T'], $this->trace($class, 'compacted'));
		self::assertSame(['next' => 'exposed:T'], $this->trace($class, 'variableVariable'));
		self::assertSame(['next' => 'cloneHolds:T'], $this->trace($class, 'clonedHolder'));
		self::assertSame(['next' => 'destructured:T (maybe)'], $this->trace($class, 'destructuredLiteral'));
		self::assertSame(['next' => 'opaque:unbound:?:T'], $this->trace($class, 'extraArgument'));
	}

	public function testABodyWithGotoIsNotRead(): void
	{
		$class = Jumps::class;
		self::assertSame(
			['next' => 'afterForward, opaque:unreadable:' . Jumps::class . '::forward():@this,T'],
			$this->trace($class, 'skipping'),
		);
		self::assertSame(
			['next' => 'opaque:unreadable:' . Jumps::class . '::backward():@this,T'],
			$this->trace($class, 'looping'),
		);
		self::assertSame(['next' => 'escaped:@this,T'], $this->trace($class, 'inAClosure'));
	}

	public function testAThrowNoCatchProvablyTakesLeavesTheTry(): void
	{
		$class = Catches::class;
		self::assertSame(['throw' => '', 'next' => 'afterTry, caught'], $this->trace($class, 'notMatching'));
		self::assertSame(['next' => 'afterTry, caught'], $this->trace($class, 'matchingAParent'));
		self::assertSame(
			['next' => 'exception (maybe), logic (maybe), runtime (maybe)'],
			$this->trace($class, 'firstMatchingCatch'),
		);
		self::assertSame(['throw' => '', 'next' => 'afterTry, caught'], $this->trace($class, 'unknownClass'));
		self::assertSame(['next' => 'afterTry, caught'], $this->trace($class, 'throwableCatchesAll'));
		self::assertSame(['throw' => '', 'next' => 'afterTry, caught'], $this->trace($class, 'thrownByACallee'));
	}

	public function testAReboundClosureIsNotRunOnTheLexicalThis(): void
	{
		$class = Rebinding::class;
		self::assertSame(
			['next' => 'boundToThis:T (maybe), opaque:unreadable:Closure::bind():@this'],
			$this->trace($class, 'boundToThis'),
		);
		self::assertSame(
			['next' => 'escaped:T, opaque:unreadable:Closure::bind():T'],
			$this->trace($class, 'boundToAnother'),
		);
		self::assertSame(['next' => 'escaped:T'], $this->trace($class, 'scoped'));
		self::assertSame(['next' => 'plain:T (maybe)'], $this->trace($class, 'plain'));
	}

	// A throw or exit nested in an expression runs on as the paths that do not take it; a method PHP calls by itself
	// runs on an object the trace keeps.
	public function testBailOutsAndMagicMethods(): void
	{
		$class = BailOuts::class;
		self::assertSame(['next' => 'afterThrow'], $this->trace($class, 'nestedThrow'));
		self::assertSame(['next' => 'afterExit'], $this->trace($class, 'nestedExit'));
		self::assertSame(['next' => 'toString:T'], $this->trace($class, 'stringConversion'));
		self::assertSame(['next' => 'count:T'], $this->trace($class, 'counted'));
		self::assertSame(['next' => 'iterator:T'], $this->trace($class, 'iterated'));
		self::assertSame(
			['next' => 'offsetExists:T, offsetGet:T, offsetSet:T, offsetUnset:T'],
			$this->trace($class, 'arrayAccess'),
		);
		self::assertSame(
			['next' => 'get:T, opaque:unresolved:?:T,new:MagicHolder, set:T'],
			$this->trace($class, 'magicProperties'),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAFiberClosureRunsWhereTheFiberIsCreated(): void
	{
		self::assertSame(
			['next' => 'inFiber:T (maybe), opaque:unreadable:Fiber::__construct():'],
			$this->trace(BailOuts::class, 'fiber'),
		);
	}

	// A callable whose body the trace reads, stored where the trace does not follow it, runs there as an arm; one stored
	// into the traced object's own property runs where the class runs it.
	public function testAStoredCallableRunsWhereItIsStored(): void
	{
		$class = StoredCallables::class;
		self::assertSame(['next' => 'stored:T (maybe)'], $this->trace($class, 'intoAnUntrackedObject'));
		self::assertSame(['next' => 'static:T (maybe)'], $this->trace($class, 'intoAStatic'));
		self::assertSame(['next' => 'byReference:T (maybe)'], $this->trace($class, 'byReference'));
		self::assertSame(['next' => ''], $this->trace($class, 'unreadable'));
		self::assertSame(['next' => ''], $this->trace($class, 'ownProperty'));
	}

	public function testAFinallyBlockRunsOnEveryWayOutButExit(): void
	{
		self::assertSame(['next' => 'finally, tryEnd (maybe)'], $this->trace(FinallyBlocks::class, 'onReturn'));
		self::assertSame(['throw' => 'finally'], $this->trace(FinallyBlocks::class, 'onThrow'));
		self::assertSame(
			['next' => 'afterLoop, finally (maybe)'],
			$this->trace(FinallyBlocks::class, 'onBreakAndContinue'),
		);
		self::assertSame(['next' => 'finally'], $this->trace(FinallyBlocks::class, 'returnReplacesAThrow'));
		self::assertSame(['throw' => ''], $this->trace(FinallyBlocks::class, 'throwReplacesAReturn'));
		self::assertSame(['exit' => ''], $this->trace(FinallyBlocks::class, 'notOnExit'));
		self::assertSame(['next' => 'caught, finally'], $this->trace(FinallyBlocks::class, 'afterACatch'));
	}

}
