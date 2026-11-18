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
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FinallyBlocks;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\FirstClassCallables;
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
			['next' => 'helper:T (maybe), opaque:unresolved:?:T'],
			$this->trace(FirstClassCallables::class, 'invokedThroughALocal'),
		);
		self::assertSame(
			['next' => 'helperStatic (maybe), kept'],
			$this->trace(FirstClassCallables::class, 'handedToACall'),
		);
		self::assertSame(
			['next' => 'beforeInvoking, helper:T (maybe), opaque:unresolved:?:T'],
			$this->trace(FirstClassCallables::class, 'invokedAfterItsEffectIsRead'),
		);
		self::assertSame(
			['next' => 'afterCreatingAStop'],
			$this->trace(FirstClassCallables::class, 'createdBeforeAStop'),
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
