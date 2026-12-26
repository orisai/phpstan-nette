<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;

final class ConditionTermTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, bool, list<string>}>
	 */
	public static function conditionProvider(): iterable
	{
		yield 'one' => ['$this->on', false, ['$this->on']];
		yield 'and' => ['$a && ($b and !$c)', false, ['$a', '$b', '!$c']];
		yield 'or' => ['$a || $b', false, ['$a || $b']];
		yield 'negated and' => ['$a && $b', true, ['!($a && $b)']];
		yield 'negated or' => ['!($a or $b || !$c)', false, ['!$a', '!$b', '$c']];
		yield 'double negation' => ['!!$a', false, ['$a']];
		yield 'object checked by its class' => ['$a instanceof A && !$b instanceof B', false, ['$a', '!$b']];
		yield 'class of a variable' => ['$a instanceof $b', false, ['$a instanceof $b']];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider conditionProvider
	 */
	public function testTerms(string $condition, bool $negated, array $expected): void
	{
		self::assertSame(
			$expected,
			array_map(
				static fn (ConditionTerm $term): string => $term->normalised(),
				self::terms($condition, $negated),
			),
		);
	}

	public function testATermIsPrintedAsWritten(): void
	{
		self::assertSame('!$a instanceof A', self::terms('!$a instanceof A')[0]->asWritten());
	}

	public function testVariables(): void
	{
		self::assertSame(['this', 'a'], self::terms('$this->has($a)')[0]->variables());
		self::assertTrue(self::terms('$this->has($this->a)')[0]->readsOnlyThis());
		self::assertFalse(self::terms('$this->has($a)')[0]->readsOnlyThis());
		self::assertFalse(self::terms('$this->a = 1')[0]->readsOnlyThis());
		self::assertFalse(self::terms('$this->has(function () {})')[0]->readsOnlyThis());
	}

	/**
	 * @return non-empty-list<ConditionTerm>
	 */
	private static function terms(string $condition, bool $negated = false): array
	{
		$statement = ((new ParserFactory())->createForHostVersion()->parse("<?php $condition;") ?? [])[0] ?? null;
		self::assertInstanceOf(Expression::class, $statement);

		return ConditionTerm::termsOf($statement->expr, $negated);
	}

}
