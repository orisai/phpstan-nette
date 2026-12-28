<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\OpenResolutions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class OpenResolutionsTest extends BaseTestCase
{

	public function testAPassAsksForWhatThePassesBeneathItAskFor(): void
	{
		$resolutions = new OpenResolutions();
		$resolutions->ask('no pass open');
		$inner = [];
		[, $asked] = $resolutions->during(static function () use ($resolutions, &$inner): int {
			$resolutions->ask('a');
			[$count, $inner] = $resolutions->during(static function () use ($resolutions): int {
				$resolutions->ask('b');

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

		$resolutions->enter('a');
		$resolutions->enter('a');
		$resolutions->enter('other');
		self::assertSame(['a'], $resolutions->among($places));
		$resolutions->leave('a');
		self::assertSame(['a'], $resolutions->among($places));
		$resolutions->leave('a');
		self::assertSame([], $resolutions->among($places));
	}

}
