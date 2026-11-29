<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use OriPhpstan\Nette\Tracing\Support\RuntimeClasses;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideMissingParentFiller;

final class RuntimeClassesTest extends BaseTestCase
{

	use VersionGroupGate;

	public function testAClassWhoseParentIsMissingDoesNotExistInsteadOfAborting(): void
	{
		self::assertFalse(RuntimeClasses::isA(self::named(OutsideMissingParentFiller::class), stdClass::class));
		self::assertFalse(RuntimeClasses::isClass(self::named(OutsideMissingParentFiller::class)));
		self::assertFalse(RuntimeClasses::isClassOrInterface(self::named(OutsideMissingParentFiller::class)));
		self::assertFalse(RuntimeClasses::isClassLike(self::named(OutsideMissingParentFiller::class)));
	}

	public function testAnInstalledClassExists(): void
	{
		self::assertTrue(RuntimeClasses::isClass(self::named(stdClass::class)));
		self::assertTrue(RuntimeClasses::isClassLike(self::named(self::class)));
		self::assertTrue(RuntimeClasses::isA(self::named(self::class), BaseTestCase::class));
		self::assertFalse(RuntimeClasses::isClass(self::named('No\\Such\\ClassAnywhere')));
	}

	private static function named(string $name): string
	{
		return $name;
	}

}
