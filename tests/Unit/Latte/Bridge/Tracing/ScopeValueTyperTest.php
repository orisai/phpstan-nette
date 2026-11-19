<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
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

final class ScopeValueTyperTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testDescriptionsAreTypesTheTemplateCanDeclare(): void
	{
		self::assertSame(
			'int|string',
			ScopeValueTyper::describe(new UnionType([new IntegerType(), new StringType()])),
		);
		self::assertSame(
			stdClass::class,
			ScopeValueTyper::describe(
				new StaticType(self::createReflectionProvider()->getClass(stdClass::class)),
			),
		);
		self::assertSame(
			"1|'x'",
			ScopeValueTyper::describe(new UnionType([new ConstantStringType('x'), new ConstantIntegerType(1)])),
		);
		self::assertSame('mixed', ScopeValueTyper::describe(new NeverType()));
		self::assertSame('mixed', ScopeValueTyper::describe(new ErrorType()));
		self::assertSame('mixed', ScopeValueTyper::describe(new ObjectType('class@anonymous/a.php:3$0')));
		self::assertSame('array<mixed>', ScopeValueTyper::describe(new ArrayType(new MixedType(), new MixedType())));
		self::assertSame(
			'array<int, mixed>',
			ScopeValueTyper::describe(new ArrayType(new IntegerType(), new MixedType())),
		);
		self::assertSame('mixed', ScopeValueTyper::describe(new ObjectType(Closure::class)));
		self::assertSame(
			'string|false',
			ScopeValueTyper::describe(
				self::getContainer()->getByType(TypeStringResolver::class)->resolve(
					'($throw is true ? string : string|false)',
				),
			),
		);
	}

}
