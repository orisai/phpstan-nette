<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use OriPhpstan\Nette\Latte\Includes\TagArgument;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class TagArgumentTest extends BaseTestCase
{

	/**
	 * @param TagArgument::LITERAL_* $kind
	 *
	 * @dataProvider provideLiterals
	 */
	public function testALiteralIsTypedByItsValueWhereAPhpDocTypeSpellsIt(
		string $kind,
		string $text,
		string $type
	): void
	{
		self::assertSame($type, TagArgument::literalType($kind, $text));
	}

	/**
	 * @return iterable<string, array{TagArgument::LITERAL_*, string, string}>
	 */
	public function provideLiterals(): iterable
	{
		yield 'integer' => [TagArgument::LITERAL_INT, '42', '42'];
		yield 'zero' => [TagArgument::LITERAL_INT, '0', '0'];
		yield 'negative integer' => [TagArgument::LITERAL_INT, '-1', '-1'];
		yield 'hexadecimal integer' => [TagArgument::LITERAL_INT, '0x1A', 'int'];
		yield 'integer with a separator' => [TagArgument::LITERAL_INT, '1_000', 'int'];
		yield 'octal integer' => [TagArgument::LITERAL_INT, '017', 'int'];
		yield 'integer beyond the platform' => [TagArgument::LITERAL_INT, '99999999999999999999', 'int'];
		yield 'float' => [TagArgument::LITERAL_FLOAT, '1.5', 'float'];
		yield 'single-quoted string' => [TagArgument::LITERAL_STRING, "'add'", "'add'"];
		yield 'double-quoted string' => [TagArgument::LITERAL_STRING, '"add"', "'add'"];
		yield 'interpolating string' => [TagArgument::LITERAL_STRING, '"$a"', 'string'];
		yield 'string with a quote' => [TagArgument::LITERAL_STRING, "'it\\'s'", 'string'];
		yield 'string ending a comment' => [TagArgument::LITERAL_STRING, "'a*/b'", 'string'];
		yield 'string with a line break' => [TagArgument::LITERAL_STRING, "'a\nb'", 'string'];
		yield 'true' => [TagArgument::LITERAL_BOOL, 'TRUE', 'true'];
		yield 'false' => [TagArgument::LITERAL_BOOL, 'false', 'false'];
		yield 'null' => [TagArgument::LITERAL_NULL, 'NULL', 'null'];
	}

}
