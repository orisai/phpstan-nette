<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Unit;

use OriPhpstan\Nette\Forms\Catalog\ChoiceKeys;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\EnumRuleSize;

final class ChoiceKeysTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @dataProvider provideWrittenValues
	 */
	public function testAWrittenValueIsAKeyAsNetteFindsIt(string $keys, string $value, string $expected): void
	{
		self::assertSame($expected, ChoiceKeys::isKey(self::type($keys), self::type($value))->describe());
	}

	/**
	 * @return iterable<array{string, string, string}>
	 */
	public static function provideWrittenValues(): iterable
	{
		yield ['int', "'5'", 'Yes'];
		yield ['int', "'05'", 'No'];
		yield ['int', "'zz'", 'No'];
		yield ['int', "1|'zz'", 'Maybe'];
		yield ['int', 'numeric-string', 'Maybe'];
		yield ['int', 'string', 'Maybe'];
		yield ['int', 'int<1, 5>', 'Yes'];
		yield ['int', 'bool', 'Maybe'];
		yield ['int', '1.5', 'No'];
		yield ['int', 'float', 'Yes'];
		yield ['int', 'Stringable', 'Yes'];
		yield ['int|string', 'string', 'Yes'];
		yield ['string', '5', 'Yes'];
		yield ['string', 'int', 'Yes'];
		yield ["'a'|'b'", "'a'", 'Yes'];
		yield ["'a'|'b'", "'a'|'c'", 'Maybe'];
		yield ["'a'|'b'", 'string', 'Maybe'];
		yield ["'a'|'b'", 'int', 'No'];
		yield ['1|2', '1|2', 'Yes'];
		yield ['1|2', 'string', 'Maybe'];
		yield ['1|2', 'int', 'Maybe'];
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAnEnumCaseIsItsBackingValue(): void
	{
		$enum = self::type('\\' . EnumRuleSize::class);
		self::assertTrue(ChoiceKeys::isKey(self::type('int|string'), $enum)->yes());
		self::assertTrue(ChoiceKeys::isKey(self::type("'none'"), $enum)->no());
	}

	/**
	 * @dataProvider provideItems
	 */
	public function testKeysOfItems(string $items, bool $useKeys, ?string $expected): void
	{
		$keys = ChoiceKeys::ofItems(self::type($items), $useKeys);
		self::assertSame($expected, $keys === null ? null : $keys->describe(VerbosityLevel::precise()));
	}

	/**
	 * @return iterable<array{string, bool, string|null}>
	 */
	public static function provideItems(): iterable
	{
		yield ['array<int, string>', true, 'int'];
		yield ['array<int, string>', false, 'string'];
		yield ['array<int>', false, 'int'];
		yield ["array<'a'|'b'>", false, "'a'|'b'"];
		yield ['array<string>', true, null];
		yield ['array<mixed>', true, null];
		yield ['array<string, mixed>', true, null];
		yield ['array<string, array<int, string>>', true, 'int'];
		yield ['array{a: string, b?: string}', true, "'a'|'b'"];
		yield ['array{g: array{a: string}, b: string}', true, "'a'|'b'"];
		yield ['array{a: string, b: mixed}', true, null];
		yield ['array{}', true, null];
		yield ['string', true, null];
		yield ['array<int, string>|null', true, null];
	}

	public function testItemsForeignToTheTagLeaveItsKeys(): void
	{
		$within = static fn (string $items, string $domain): string => ChoiceKeys::within(
			self::type($items),
			self::type($domain),
		)->describe(VerbosityLevel::precise());
		self::assertSame('int', $within('int|string', 'int'));
		self::assertSame("'a'", $within('string', "'a'"));
		self::assertSame('int', $within('string', 'int'));
	}

	private static function type(string $type): Type
	{
		return self::getContainer()->getByType(TypeStringResolver::class)->resolve($type);
	}

}
