<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Trace\Unit\Fixtures\Soundness85\CloneWith;
use Tests\OriPhpstan\Trace\Unit\Fixtures\Soundness85\ConstantClosures;
use Tests\OriPhpstan\Trace\Unit\Fixtures\Soundness85\Pipes;

// The PHP 8.5 constructs the core reads, parsed as PHP 8.5 on any runtime that can run PHPStan.
final class SoundnessPhp85Test extends PHPStanTestCase
{

	use TracesFixtures;

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/php85.neon'];
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPipeCallsItsCallableWithTheValue(): void
	{
		self::assertSame(['next' => 'given:T, piped:T'], $this->trace(Pipes::class, 'pipedMethod'));
		self::assertSame(['next' => 'inClosure:T'], $this->trace(Pipes::class, 'pipedClosure'));
		self::assertSame(['next' => 'recorded:T'], $this->trace(Pipes::class, 'pipedStatic'));
		self::assertSame(['next' => 'chained:T, given:T'], $this->trace(Pipes::class, 'chained'));
	}

	// A closure in a constant expression (a parameter's default) is no callable the trace created: invoking it is an
	// opaque call handed its arguments.

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAClosureInAConstantExpressionOpens(): void
	{
		self::assertSame(['next' => 'opaque:unresolved:?:T'], $this->trace(ConstantClosures::class, 'defaultClosure'));
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testACloneWithPropertiesHoldsWhatItIsGiven(): void
	{
		self::assertSame(['next' => 'cloneHolds:T'], $this->trace(CloneWith::class, 'intoAKeptObject'));
		self::assertSame(['next' => 'escaped:T'], $this->trace(CloneWith::class, 'intoAnObjectNotKept'));
	}

}
