<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use ArrayObject;
use Countable;
use OriPhpstan\Nette\Forms\Component\Subtypes;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use SplObjectStorage;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Traversable;

final class SubtypesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{Type, bool}>
	 */
	public static function provideTypes(): iterable
	{
		yield 'the class' => [new ObjectType(Countable::class), true];
		yield 'a subclass of the second class' => [new ObjectType(ArrayObject::class), true];
		yield 'a union with a subclass' => [
			new UnionType([new ObjectType(SplObjectStorage::class), new ObjectType(stdClass::class)]),
			true,
		];

		yield 'a nullable subclass' => [new UnionType(
			[new ObjectType(SplObjectStorage::class), new NullType()],
		), false];

		yield 'another class' => [new ObjectType(stdClass::class), false];
		yield 'an unknown class' => [new ObjectType('Unknown'), false];
		yield 'an object' => [new ObjectWithoutClassType(), false];
		yield 'mixed' => [new MixedType(), false];
		yield 'a string' => [new StringType(), false];
	}

	/**
	 * @dataProvider provideTypes
	 */
	public function testAClassNamedByTheType(Type $type, bool $named): void
	{
		$subtypes = new Subtypes(Traversable::class, Countable::class);

		self::assertSame($named, $subtypes->areNamedBy($type));
		self::assertSame($named, $subtypes->areNamedBy($type));
	}

}
