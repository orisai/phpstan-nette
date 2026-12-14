<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use OriPhpstan\Nette\Dic\Inject\InjectMembers;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures\InjectedService;
use Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures\ReadOnlyInjectService;
use const PHP_VERSION_ID;

final class InjectMembersTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheMembersNetteDiSets(): void
	{
		$class = self::createReflectionProvider()->getClass(InjectedService::class);
		self::assertSame(['injectDependency'], InjectMembers::methods($class));

		$properties = [];
		foreach (['fromMethod', 'annotated', 'attributed', 'notInjected'] as $name) {
			$properties[$name] = InjectMembers::isProperty($class->getNativeProperty($name), $name);
		}

		self::assertSame(
			['fromMethod' => false, 'annotated' => true, 'attributed' => true, 'notInjected' => false],
			$properties,
		);
	}

	/** nette/di refuses a read-only inject property, so nothing fills it. */
	public function testAReadOnlyInjectPropertyIsNotInjected(): void
	{
		if (PHP_VERSION_ID < 80_100) {
			self::markTestSkipped('Read-only properties need PHP 8.1.');
		}

		$class = self::createReflectionProvider()->getClass(ReadOnlyInjectService::class);
		self::assertFalse(InjectMembers::isProperty($class->getNativeProperty('readOnly'), 'readOnly'));
	}

}
