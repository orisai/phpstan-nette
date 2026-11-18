<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\CallableValues;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Conditions;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FinallyBlocks;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FirstClassCallables;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\PropertyHooks;
use function assert;
use function implode;
use function realpath;
use function strlen;
use function strncmp;

// Every construct the core reads, each method's whole result: the marks every way out of it carries, by how it leaves.
final class SoundnessTest extends PHPStanTestCase
{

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
			['next' => 'compared (maybe), helper: (maybe), opaque:unreadable:array_map():fn, opaque:unreadable:usort():fn'],
			$this->trace($class, 'arrayMap'),
		);
		self::assertSame(['next' => 'inArrow:T, inClosure:T'], $this->trace($class, 'closureInALocal'));
		self::assertSame(
			['next' => 'first:T (maybe), second:T (maybe)'],
			$this->trace($class, 'closureInALocalWrittenTwice'),
		);
		self::assertSame(['next' => 'captured:T'], $this->trace($class, 'capturedWhereCreated'));
		self::assertSame(['next' => 'immediately:T'], $this->trace($class, 'immediatelyInvoked'));
		self::assertSame(['next' => 'invoked:T, opaque:unresolved:?:T'], $this->trace($class, 'invokable'));
		self::assertSame(['next' => 'named:T, opaque:unresolved:?:T'], $this->trace($class, 'stringCallable'));
		self::assertSame(
			['next' => 'atShutdown:T (maybe), escaped:T,fn, opaque:unreadable:register_shutdown_function():T,fn'],
			$this->trace($class, 'keptForLater'),
		);
		self::assertSame(['next' => 'escaped:T,fn'], $this->trace($class, 'returned'));
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPropertyHookRunsWhereThePropertyIsAccessed(): void
	{
		$class = PropertyHooks::class;
		self::assertSame(['next' => 'set:T'], $this->trace($class, 'write'));
		self::assertSame(['next' => 'get, read:'], $this->trace($class, 'read'));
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

	/**
	 * @param class-string $class
	 * @return array<string, string>
	 */
	public function trace(string $class, string $method): array
	{
		$reflectionProvider = self::createReflectionProvider();
		$root = realpath(__DIR__ . '/Fixtures/Soundness');
		self::assertNotFalse($root);

		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$composer = new Composer(
			$reflectionProvider,
			new MethodSummaries($parser),
			new CallResolver(),
			new VendorBoundary(static fn (string $file): bool => strncmp($file, $root, strlen($root)) === 0),
			new TracedValueHooks(),
			$reflectionProvider->getClass($class),
		);

		$flow = $composer->invokeNamed($method, [new PathState([], new MarkState([]))]);
		$result = [];
		foreach ($flow->buckets() as $bucket) {
			$joined = null;
			foreach ($flow->states($bucket) as $state) {
				$joined = $joined === null ? $state->getDomain() : $joined->joinedWith($state->getDomain(), '');
			}

			assert($joined instanceof MarkState);
			$marks = [];
			foreach ($joined->getMarks() as $mark => $certainty) {
				$marks[] = $mark . ($certainty === 'always' ? '' : ' (maybe)');
			}

			$result[$bucket] = implode(', ', $marks);
		}

		return $result;
	}

}
