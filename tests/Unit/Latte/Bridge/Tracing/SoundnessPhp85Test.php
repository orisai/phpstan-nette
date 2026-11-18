<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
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

}
