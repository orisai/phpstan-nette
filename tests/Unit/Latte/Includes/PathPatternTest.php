<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Generator;
use OriPhpstan\Nette\Latte\Includes\PathPattern;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class PathPatternTest extends BaseTestCase
{

	private const TEMPLATES = [
		'app/_field.number.latte',
		'app/_field.text.latte',
		'app/_other.latte',
		'app/page.latte',
		'app/sub/_field.text.latte',
		'app/sub/row.latte',
		'lib/_field.text.latte',
		'lib/row.latte',
	];

	/**
	 * @param array<string, list<string>> $constants
	 * @param list<string> $expected
	 *
	 * @dataProvider provideExpressions
	 */
	public function testMatching(string $expression, array $constants, array $expected): void
	{
		self::assertSame(
			$expected,
			PathPattern::matching(
				PathPattern::ofExpression($expression),
				$constants,
				'app/page.latte',
				self::TEMPLATES,
			),
		);
	}

	/**
	 * @return Generator<string, array{string, array<string, list<string>>, list<string>}>
	 */
	public static function provideExpressions(): Generator
	{
		$fields = ['app/_field.number.latte', 'app/_field.text.latte'];

		yield 'the text around an interpolated value' => ['"_field.$t.latte"', [], $fields];

		yield 'a concatenation' => ["'_field.' . \$t . '.latte'", [], $fields];

		yield 'any expression as a value' => ['"_field.{$item->type()}.latte"', [], $fields];

		yield 'the strings a variable may be' => ['"_field.$t.latte"', ['t' => ['text', 'missing']], ['app/_field.text.latte']];

		yield 'a variable twice' => ['"$t/$t.latte"', ['t' => ['sub', 'row']], []];

		yield 'the literals of a ternary' => ["'_' . (\$x ? 'other' : 'field.text') . '.latte'", [], ['app/_field.text.latte', 'app/_other.latte']];

		yield 'the literals of a match' => ["match (\$x) { 1 => '_other.latte', default => 'sub/row.latte' }", [], ['app/_other.latte', 'app/sub/row.latte']];

		yield 'a default of a value' => ["'sub/' . (\$x ?? 'row') . '.latte'", [], ['app/sub/_field.text.latte', 'app/sub/row.latte']];

		yield 'the strings of a constant' => [
			"Files::ROW . '.latte'",
			['Files::ROW' => ['_other']],
			['app/_other.latte'],
		];

		yield 'any value of an unknown constant' => ["'_field.' . \\App\\Files::TYPE . '.latte'", [], $fields];

		yield 'a constant of the class of the template' => ["'_field.' . self::TYPE . '.latte'", [], $fields];

		yield 'a global constant' => ['TYPE . ".latte"', ['::TYPE' => ['_other']], ['app/_other.latte']];

		yield 'a number' => ["'_field.' . 1 . '.latte'", [], []];

		yield 'a directory above' => ['"../lib/$t.latte"', [], ['lib/_field.text.latte', 'lib/row.latte']];

		yield 'a directory known at runtime' => ["\$dir . '/row.latte'", [], ['app/sub/row.latte', 'lib/row.latte']];

		yield 'the extension only, in the directory of the template and below' => [
			'"$t.latte"',
			[],
			[...$fields, 'app/_other.latte', 'app/sub/_field.text.latte', 'app/sub/row.latte'],
		];

		yield 'no text' => ['$file', [], []];

		yield 'no text, but the strings a variable may be' => ['$file', ['file' => ['_other.latte']], ['app/_other.latte']];

		yield 'a call' => ["path('row.latte')", [], []];

		yield 'a variable of a computed name' => ['"_field.${$t}.latte"', ['t' => ['text']], $fields];

		yield 'the template itself' => ["\$x ? 'page.latte' : '_other.latte'", [], ['app/_other.latte']];

		yield 'no expression' => ['"_field', [], []];

		yield 'a statement' => ['if (true) { }', [], []];
	}

	/**
	 * @param array<string, list<string>> $constants
	 *
	 * @dataProvider provideExact
	 */
	public function testTheOnePathAnExpressionNames(string $expression, array $constants, ?string $expected): void
	{
		self::assertSame($expected, PathPattern::exact(PathPattern::ofExpression($expression), $constants));
	}

	/**
	 * @return Generator<string, array{string, array<string, list<string>>, string|null}>
	 */
	public static function provideExact(): Generator
	{
		yield 'literals' => ["'a' . 1 . '.latte'", [], 'a1.latte'];

		yield 'a known expression' => ["'a/' . \$row->file()", ['($row->file())' => ['row.latte']], 'a/row.latte'];

		yield 'an unknown expression' => ['rowFile()', [], null];

		yield 'a known constant' => ['Files::ROW', ['Files::ROW' => ['/app/row.latte']], '/app/row.latte'];

		yield 'an unknown constant' => ['Files::ROW', [], null];

		yield 'two paths' => ["\$x ? 'a.latte' : 'b.latte'", [], null];

		yield 'a part known at runtime' => ['Files::DIR . $x', ['Files::DIR' => ['/app/']], null];
	}

	public function testAnExpressionIsNoConstant(): void
	{
		self::assertSame(['(Files::row())'], PathPattern::variables(PathPattern::ofExpression('Files::row()')[0]));
		self::assertFalse(PathPattern::isConstant('(Files::row())'));
		self::assertSame('Files::row()', PathPattern::expressionOf('(Files::row())'));
		self::assertNull(PathPattern::expressionOf('Files::ROW'));
	}

	public function testMoreAlternativesThanTheCapAreAValue(): void
	{
		$part = "(\$x ? 'a' : (\$x ? 'b' : (\$x ? 'c' : 'd')))";

		self::assertCount(64, PathPattern::ofExpression("$part . $part . $part"));
		self::assertSame(["\0\0"], PathPattern::ofExpression("$part . $part . $part . $part"));
	}

	public function testMoreStringsOfAVariableThanTheCapAreAnyValue(): void
	{
		$strings = [];
		for ($i = 0; $i <= 64; $i++) {
			$strings[] = "s$i";
		}

		self::assertSame(
			['app/_field.number.latte', 'app/_field.text.latte'],
			PathPattern::matching(["_field.\0t\0.latte"], ['t' => $strings], 'app/page.latte', self::TEMPLATES),
		);
	}

}
