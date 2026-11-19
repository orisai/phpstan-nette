<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class TypeDescriptionUnionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testJoinedDescriptionsAreOneNormalisedUnion(): void
	{
		$union = new TypeDescriptionUnion(self::getContainer()->getByType(TypeStringResolver::class));

		self::assertSame('int', $union->of(['0', 'int']));
		self::assertSame('bool', $union->of(['bool', 'false']));
		self::assertSame('string|null', $union->of(['non-falsy-string', 'null', 'string']));
		self::assertSame('stdClass|null', $union->of(['null|stdClass', 'stdClass|null']));
		self::assertSame('int', $union->ofKeys([0 => true, 'int' => true]));
		self::assertSame($union->of(['Foo', 'Closure(): int']), $union->of(['Closure(): int', 'Foo']));
		self::assertSame('(Closure(): int)|Foo', $union->of(['Closure(): int', 'Foo']));
		self::assertSame('0', $union->of(['0']));
		self::assertSame('string|null', $union->of(['string|null', 'null']));
		self::assertSame('mixed', $union->of(['mixed', 'null']));
	}

	public function testADescriptionPHPStanCannotReadIsJoinedAsWritten(): void
	{
		$union = new TypeDescriptionUnion(self::getContainer()->getByType(TypeStringResolver::class));

		self::assertSame('(array{)|(int)', $union->of(['int', 'array{']));
	}

}
