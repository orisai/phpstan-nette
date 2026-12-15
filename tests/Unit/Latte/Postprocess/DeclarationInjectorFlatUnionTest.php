<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class DeclarationInjectorFlatUnionTest extends BaseTestCase
{

	/**
	 * @param list<string> $types
	 *
	 * @dataProvider provideTypes
	 */
	public function testTypesJoinAsOneFlatUnion(array $types, string $expected): void
	{
		self::assertSame($expected, DeclarationInjector::flatUnion($types));
	}

	/**
	 * @return iterable<string, array{list<string>, string}>
	 */
	public static function provideTypes(): iterable
	{
		yield 'mixed absorbs the others' => [['int', 'mixed'], 'mixed'];
		yield 'nullable splits into its type and null' => [['?int', 'string'], 'int|null|string'];
		yield 'a union member flattens' => [['int|string', 'bool'], 'bool|int|string'];
		yield 'list syntax arrays stay apart' => [['int[]', 'string[]'], 'int[]|string[]'];
		yield 'equal list syntax arrays are one' => [['int[]', 'int[]'], 'int[]'];
		yield 'generic arrays stay apart' => [
			['array<int, string>', 'array<int, Foo>'],
			'array<int, Foo>|array<int, string>',
		];

		yield 'generic arrays differing in case only are one' => [
			['array<int, Foo>', 'array<int, foo>'],
			'array<int, foo>',
		];
	}

}
