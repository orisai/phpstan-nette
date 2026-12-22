<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Type\ReplicatorObjectType;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class ReplicatorObjectTypeTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAnIntegerOffsetIsARowAndTheTypeIsNoPlainObject(): void
	{
		$type = new ReplicatorObjectType(Container::class);

		self::assertTrue($type->hasOffsetValueType(new IntegerType())->maybe());
		self::assertTrue($type->equals(new ReplicatorObjectType(Container::class)));
		self::assertFalse($type->equals(new ObjectType(Container::class)));
	}

}
