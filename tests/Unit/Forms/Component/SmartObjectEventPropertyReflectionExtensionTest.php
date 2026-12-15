<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Nette\Forms\Form;
use OriPhpstan\Nette\Forms\Component\SmartObjectEventPropertyReflectionExtension;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * An `on*` event property a SmartObject class declares natively keeps its native reflection; the virtual one has no
 * doc comment, no deprecation and takes a new type on assignment.
 */
final class SmartObjectEventPropertyReflectionExtensionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../Inference/phpstan-test.neon'];
	}

	public function testNativeEventPropertyKeptNative(): void
	{
		$form = self::getContainer()->getByType(ReflectionProvider::class)->getClass(Form::class);

		self::assertFalse($this->extension()->hasProperty($form, 'onSuccess'));
	}

	public function testVirtualEventProperty(): void
	{
		$form = self::getContainer()->getByType(ReflectionProvider::class)->getClass(Form::class);
		$property = $this->extension()->getProperty($form, 'onCustom');

		self::assertNull($property->getDocComment());
		self::assertNull($property->getDeprecatedDescription());
		self::assertTrue($property->canChangeTypeAfterAssignment());
	}

	private function extension(): SmartObjectEventPropertyReflectionExtension
	{
		return self::getContainer()->getByType(SmartObjectEventPropertyReflectionExtension::class);
	}

}
