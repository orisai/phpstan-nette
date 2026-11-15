<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\AssignedValueTyper;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ArrayType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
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
		self::assertSame('array<mixed>', AssignedValueTyper::describe(new ArrayType(new MixedType(), new MixedType())));
		self::assertSame(
			'array<int, mixed>',
			AssignedValueTyper::describe(new ArrayType(new IntegerType(), new MixedType())),
		);
		self::assertSame('mixed', AssignedValueTyper::describe(new ObjectType(Closure::class)));
		self::assertSame(
			'string|false',
			AssignedValueTyper::describe(
				self::getContainer()->getByType(TypeStringResolver::class)->resolve(
					'($throw is true ? string : string|false)',
				),
			),
		);
	}

}
