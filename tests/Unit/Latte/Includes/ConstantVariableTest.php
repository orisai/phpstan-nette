<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Generator;
use OriPhpstan\Nette\Latte\Includes\ConstantVariable;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class ConstantVariableTest extends BaseTestCase
{

	/**
	 * @param list<string>|null $expected
	 *
	 * @dataProvider provideSources
	 */
	public function testStrings(string $source, ?string $type, ?array $expected): void
	{
		self::assertSame($expected, ConstantVariable::strings($source, 't', $type));
	}

	/**
	 * @return Generator<string, array{string, string|null, list<string>|null}>
	 */
	public static function provideSources(): Generator
	{
		$include = '{include "_$t.latte"}';

		yield 'a union of literals' => ["{varType 'a'|\"b\" \$t}$include", "'a'|\"b\"", ['a', 'b']];

		yield 'one literal' => [$include, "'a'", ['a']];

		yield 'another type' => [$include, "'a'|string", null];

		yield 'a declared variable the template assigns' => ["{var \$t = 'c'}$include", "'a'|'b'", null];

		yield 'a declared variable a loop assigns' => ["{foreach \$all as \$t}$include{/foreach}", "'a'", null];

		yield 'a declared variable compared and passed' => ["{if \$t == 'a' && \$t === 'b'}{include x.latte, a => \$t}{/if}", "'a'", ['a']];

		yield 'a variable given by nothing seen' => [$include, null, null];

		yield 'a {var}' => ["{var \$t = 'a'}$include", null, ['a']];

		yield 'a {var} of another value' => ["{var \$t = foo()}$include", null, null];

		yield 'two values' => ["{var \$t = 'a'}{if \$x}{var \$t = 'b'}{/if}$include", null, ['a', 'b']];

		yield 'a value read before' => ["$include{var \$t = 'a'}", null, null];

		yield 'a loop' => ["{foreach ['a', \"b\", 'a'] as \$t}$include{/foreach}", null, ['a', 'b']];

		yield 'an attribute loop' => ["<p n:foreach=\"['a', 'b'] as \$t\">$include</p>", null, ['a', 'b']];

		yield 'a loop of more than literals' => ["{foreach ['a', \$b] as \$t}$include{/foreach}", null, null];

		yield 'a loop of keys' => ["{foreach ['a'] as \$t => \$v}$include{/foreach}", null, null];

		yield 'a loop and an assignment' => ["{foreach ['a'] as \$t}{do \$t .= 'x'}$include{/foreach}", null, null];

		yield 'a block, which another template may render alone' => ["{var \$t = 'a'}{block x}$include{/block}", null, null];

		yield 'a longer name' => ["{var \$t = 'a'}{var \$type = foo()}$include", null, ['a']];
	}

}
