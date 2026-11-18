<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Php85\CloneWithControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Php85\PipeControl;

// Renderers using the PHP 8.5 constructs the core reads, parsed as PHP 8.5.
final class SoundnessPhp85Test extends PHPStanTestCase
{

	use DescribesRenderContexts;
	use VersionGroupGate;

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
		self::assertSame([
			PipeControl::class . '::renderClosure() Soundness/t.latte: fromClosure',
			PipeControl::class . '::renderMethod() Soundness/t.latte: filled',
			PipeControl::class . '::renderUnpiped() Soundness/t.latte: ',
		], $this->described(PipeControl::class));
	}

	// A clone with properties (PHP 8.5) of an object the trace keeps holds what it held and what is given; a clone of
	// the template itself is another object, which leaves the template as it is.

	/**
	 * @requires PHP >= 8.4
	 */
	public function testACloneWithPropertiesHoldsWhatItIsGiven(): void
	{
		self::assertSame([
			CloneWithControl::class . '::renderHolder() Soundness/t.latte: cloned',
			CloneWithControl::class . '::renderTemplate() Soundness/t.latte: ',
		], $this->described(CloneWithControl::class));
	}

}
