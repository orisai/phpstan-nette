<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\BenevolentUnionType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function get_class;

final class TypeCanonicalizerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::getContainer();
	}

	public function testUnhandledCompoundTypeDegradesToMixed(): void
	{
		$unhandled = new class ([new ObjectType('Foo'), new ObjectType('Bar')]) extends IntersectionType
		{

		};

		self::assertInstanceOf(MixedType::class, TypeCanonicalizer::canonicalize($unhandled));
	}

	public function testBenevolentUnionStaysBenevolent(): void
	{
		$union = new BenevolentUnionType([new IntegerType(), new StringType()]);

		$canonical = TypeCanonicalizer::canonicalize($union);

		self::assertSame(BenevolentUnionType::class, get_class($canonical));
		self::assertSame('(int|string)', $canonical->describe(VerbosityLevel::precise()));
	}

	public function testPlainUnionStaysPlain(): void
	{
		$union = new UnionType([new IntegerType(), new StringType()]);

		self::assertSame(UnionType::class, get_class(TypeCanonicalizer::canonicalize($union)));
	}

}
