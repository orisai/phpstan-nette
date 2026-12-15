<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Attachment;

use Nette\Application\UI\Control;
use OriPhpstan\Nette\Support\MagicProperties;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class MagicPropertiesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @param class-string $class
	 *
	 * @dataProvider Tests\OriPhpstan\Nette\Unit\Component\Attachment\ComponentModelApiFreshnessTest::provideMagicPropertiesReadingAThrowingAccessor
	 */
	public function testTheGetterIsReadFromTheTagsAsNetteReadsThem(
		string $class,
		string $property,
		string $getter
	): void
	{
		self::assertSame(
			$getter,
			MagicProperties::getter(self::createReflectionProvider()->getClass($class), $property),
		);
	}

	public function testAPropertyWithoutAGetterIsNone(): void
	{
		self::assertNull(MagicProperties::getter(
			self::createReflectionProvider()->getClass(Control::class),
			'uniqueId',
		));
	}

	public function testAPropertyNoTagDeclaresHasNoSetter(): void
	{
		self::assertNull(MagicProperties::setter(
			self::createReflectionProvider()->getClass(Control::class),
			'undeclared',
		));
	}

}
