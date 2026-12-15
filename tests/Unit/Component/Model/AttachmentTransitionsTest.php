<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use ArrayObject;
use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory\DirectFactoryControl;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class AttachmentTransitionsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAMethodOfAnInternalClassIsNotTheComponentModels(): void
	{
		self::assertTrue(
			AttachmentTransitions::isComponentModelMethod(new ReflectionMethod(Container::class, 'getComponent')),
		);
		self::assertFalse(
			AttachmentTransitions::isComponentModelMethod(new ReflectionMethod(ArrayObject::class, 'offsetSet')),
		);
	}

	public function testOnlyAFactoryBelowTheContainerIsDeclared(): void
	{
		$reflection = self::createReflectionProvider();

		self::assertTrue(AttachmentTransitions::declaresFactory($reflection->getClass(DirectFactoryControl::class)));
		self::assertFalse(AttachmentTransitions::declaresFactory($reflection->getClass(Container::class)));
	}

}
