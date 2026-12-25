<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\ChosenValues;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function implode;
use function is_string;

final class ChosenValuesTest extends BaseTestCase
{

	/**
	 * @testWith ["$a", "a"]
	 *           ["$x = $y = $a", "a"]
	 *           ["$c ? $a : $b", "a b"]
	 *           ["$a ?: $b", "a b"]
	 *           ["$a ?? $b ?? $d", "a b d"]
	 *           ["$c ? $a : ($x = $b ?? $d)", "a b d"]
	 *           ["match ($c) { 1 => $a, default => $c ? $b : $d }", "a b d"]
	 */
	public function testEachValueAnExpressionChoosesAmong(string $code, string $expected): void
	{
		$statement = ((new ParserFactory())->createForNewestSupportedVersion()->parse('<?php ' . $code . ';') ?? [])[0];
		self::assertInstanceOf(Expression::class, $statement);

		$names = [];
		foreach (ChosenValues::of($statement->expr) as $value) {
			self::assertInstanceOf(Variable::class, $value);
			$names[] = is_string($value->name) ? $value->name : '';
		}

		self::assertSame($expected, implode(' ', $names));
	}

}
