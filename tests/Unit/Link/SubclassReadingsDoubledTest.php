<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Doubled\DoubledPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Doubled\HostPresenter;

final class SubclassReadingsDoubledTest extends SubclassReadingsCase
{

	private const DOUBLED = __DIR__ . '/Fixtures/Doubled';

	public function testALinkOfAClassATestDoubleMayBeIsReportedAsNotChecked(): void
	{
		$this->analyse([self::DOUBLED . '/DoubledPresenter.php', self::DOUBLED . '/DoubledPresenterTest.php'], [
			[
				self::opaque('nope!', DoubledPresenter::class),
				12,
				'A generated or unknown test double of ' . DoubledPresenter::class
					. ' may be the object, and its links are not judged.',
			],
		]);
	}

	public function testALinkOfAClassWithAnAnonymousSubclassIsReportedAsNotChecked(): void
	{
		$this->analyse([self::DOUBLED . '/HostPresenter.php'], [
			[
				self::opaque('nope!', HostPresenter::class),
				12,
				'A subclass of ' . HostPresenter::class
					. ' PHPStan does not reflect (an anonymous class) may be the object: declare it as a named class.',
			],
		]);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/subclass-readings-doubled.neon'];
	}

}
