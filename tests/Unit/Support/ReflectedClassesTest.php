<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use ArrayAccess;
use ArrayObject;
use Nette\SmartObject;
use OriPhpstan\Nette\Support\ReflectedClasses;
use PHPStan\Testing\PHPStanTestCase;
use stdClass;
use Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults\Defaults;
use Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults\DefaultsBase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideMissingParentFiller;
use function strtolower;

final class ReflectedClassesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public static function setUpBeforeClass(): void
	{
		self::getContainer();
	}

	public function testWhatANameIs(): void
	{
		self::assertTrue(ReflectedClasses::isClass(stdClass::class));
		self::assertTrue(ReflectedClasses::isClass('\\' . Defaults::class));
		self::assertFalse(ReflectedClasses::isClass(ArrayAccess::class));
		self::assertFalse(ReflectedClasses::isClass(SmartObject::class));
		self::assertTrue(ReflectedClasses::isClassOrInterface(ArrayAccess::class));
		self::assertFalse(ReflectedClasses::isClassOrInterface(SmartObject::class));
		foreach (['', 'No\\Such\\ClassAnywhere', 'array<stdClass>', 'mixed', 'int|string'] as $name) {
			self::assertFalse(ReflectedClasses::isClassOrInterface($name), $name);
			self::assertNull(ReflectedClasses::find($name));
		}
	}

	public function testAncestors(): void
	{
		self::assertTrue(ReflectedClasses::isA(Defaults::class, DefaultsBase::class));
		self::assertTrue(ReflectedClasses::isA(Defaults::class, '\\' . Defaults::class));
		self::assertTrue(ReflectedClasses::isA(strtolower(ArrayObject::class), ArrayAccess::class));
		self::assertFalse(ReflectedClasses::isA(DefaultsBase::class, Defaults::class));
		self::assertFalse(ReflectedClasses::isA(Defaults::class, 'No\\Such\\ClassAnywhere'));
		self::assertFalse(ReflectedClasses::isA('No\\Such\\ClassAnywhere', Defaults::class));
	}

	public function testAClassWithoutItsParentIsKnownByItself(): void
	{
		self::assertTrue(ReflectedClasses::isClass(OutsideMissingParentFiller::class));
		self::assertFalse(ReflectedClasses::isA(OutsideMissingParentFiller::class, stdClass::class));
	}

}
