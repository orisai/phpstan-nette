<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\StringType;
use PHPStan\Type\UnionType;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class AssignedValueTyperTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testDescriptionsAreTypesTheTemplateCanDeclare(): void
	{
		self::assertSame(
			'int|string',
			AssignedValueTyper::describe(new UnionType([new IntegerType(), new StringType()])),
		);
		self::assertSame(
			stdClass::class,
			AssignedValueTyper::describe(
				new StaticType(self::createReflectionProvider()->getClass(stdClass::class)),
			),
		);
		self::assertSame('mixed', AssignedValueTyper::describe(new NeverType()));
		self::assertSame('mixed', AssignedValueTyper::describe(new ErrorType()));
		self::assertSame('mixed', AssignedValueTyper::describe(new ObjectType('class@anonymous/a.php:3$0')));
	}

}
