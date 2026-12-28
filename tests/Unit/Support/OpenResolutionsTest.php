<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\OpenResolutions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class OpenResolutionsTest extends BaseTestCase
{

	public function testAPassAsksForWhatThePassesBeneathItAskFor(): void
	{
		$resolutions = new OpenResolutions();
		$resolutions->ask(static fn (): string => 'no pass open');
		$inner = [];
		[, $asked] = $resolutions->during(static function () use ($resolutions, &$inner): int {
			$resolutions->ask(static fn (): string => 'a');
			[$count, $inner] = $resolutions->during(static function () use ($resolutions): int {
				$resolutions->ask(static fn (): string => 'b');

				return 1;
			});
			$resolutions->take(['c' => true]);

			return $count + 1;
		});

		self::assertSame(['a' => true, 'b' => true, 'c' => true], $asked);
		self::assertSame(['b' => true], $inner);
	}

	public function testAPlaceIsResolvedUntilItsOutermostResolutionEnds(): void
	{
		$resolutions = new OpenResolutions();
		$places = ['a' => true, 'b' => true];
		self::assertSame([], $resolutions->among($places));

		$resolutions->enter(static fn (): string => 'a');
		$resolutions->enter(static fn (): string => 'other');
		$resolutions->enter(static fn (): string => 'a');
		self::assertSame(['a'], $resolutions->among($places));
		$resolutions->leave();
		self::assertSame(['a'], $resolutions->among($places));
		$resolutions->leave();
		$resolutions->leave();
		self::assertSame([], $resolutions->among($places));
	}

}
