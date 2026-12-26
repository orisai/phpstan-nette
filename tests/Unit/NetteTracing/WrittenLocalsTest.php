<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\NetteTracing\ComponentTree\WrittenLocals;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function assert;

final class WrittenLocalsTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function provideBodies(): iterable
	{
		yield 'a read' => ['echo $a;', false];
		yield 'another variable written' => ['$b = $a;', false];
		yield 'an assignment' => ['$a = 1;', true];
		yield 'an assignment by reference' => ['$a = &$b;', true];
		yield 'an assignment with an operator' => ['$a .= "x";', true];
		yield 'unset' => ['unset($a);', true];
		yield 'the value of a loop' => ['foreach ($b as $a) {}', true];
		yield 'the key of a loop' => ['foreach ($b as $a => $c) {}', true];
		yield 'a list' => ['[, [$b, $a]] = $c;', true];
		yield 'a list in list()' => ['list($b, list($a)) = $c;', true];
		yield 'a closure by reference' => ['function () use (&$a) {};', true];
		yield 'a closure by value' => ['function () use ($a) {};', false];
		yield 'a variable variable' => ['echo $$b;', true];
		yield 'extract' => ['extract($b);', true];
		yield 'parse_str' => ['Parse_Str($b, $c);', true];
		yield 'another function' => ['strlen($a);', false];
		yield 'a function named by a variable' => ['$b($a);', false];
		yield 'global' => ['global $b;', true];
		yield 'static' => ['static $b;', true];
		yield 'a property of the variable' => ['$a->x = 1;', false];
	}

	/**
	 * @dataProvider provideBodies
	 */
	public function testWritesOfAVariable(string $body, bool $written): void
	{
		$node = self::functionLike('function f($a) { ' . $body . ' }');

		self::assertSame($written, WrittenLocals::of($node)->mayWrite('a'));
	}

	public function testTheExpressionOfAnArrowFunctionIsItsBody(): void
	{
		$node = self::functionLike('fn ($a) => $a = 1;');

		self::assertInstanceOf(ArrowFunction::class, $node);
		self::assertTrue(WrittenLocals::of($node)->mayWrite('a'));
		self::assertFalse(WrittenLocals::of($node)->mayWrite('b'));
	}

	public function testTheAnswerIsKeptWithTheBodyItWasReadFrom(): void
	{
		$node = self::functionLike('function f($a) { $a = 1; }');
		$kept = WrittenLocals::of($node);
		$copy = clone $node;
		assert($copy instanceof Function_);
		$copy->stmts = [];

		self::assertSame($kept, WrittenLocals::of($node));
		self::assertFalse(WrittenLocals::of($copy)->mayWrite('a'));
	}

	private static function functionLike(string $code): FunctionLike
	{
		$factory = new ParserFactory();
		$ast = $factory->createForHostVersion()->parse('<?php ' . $code);
		$node = (new NodeFinder())->findFirstInstanceOf($ast ?? [], FunctionLike::class);
		assert($node instanceof FunctionLike);

		return $node;
	}

}
