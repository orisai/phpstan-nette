<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use OriPhpstan\Nette\Forms\Tracing\EnclosingConditions;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class EnclosingConditionsTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string, list<string>|null}>
	 */
	public static function bodyProvider(): iterable
	{
		yield 'none' => ['add();', []];
		yield 'returned' => ['return add();', []];
		yield 'if' => ['if ($this->a) { add(); }', ['$this->a']];
		yield 'nested' => ['if ($this->a) { if ($this->b && $this->a) { add(); } }', ['$this->a', '$this->b']];
		yield 'elseif' => ['if ($this->a) {} elseif ($this->b) { add(); }', ['!$this->a', '$this->b']];
		yield 'else' => ['if ($this->a) {} elseif ($this->b) {} else { add(); }', ['!$this->a', '!$this->b']];
		yield 'after a return' => ['if ($this->a) { return; } add();', ['!$this->a']];
		yield 'after an if that goes on' => ['if ($this->a) { other(); } add();', []];
		yield 'after a return with an else' => ['if ($this->a) { return; } else { other(); } add();', []];
		yield 'in the condition' => ['if (add()) {}', []];
		yield 'in an operand of the condition' => ['if ($this->a && add()) {}', null];
		yield 'in an elseif condition' => ['if ($this->a) {} elseif (add()) {}', null];
		yield 'operator' => ['$this->a && add();', null];
		yield 'ternary' => ['$x = $this->a ? add() : null;', null];
		yield 'closure' => ['$x = function () { add(); };', null];
		yield 'loop' => ['if ($this->a) { foreach ($this->b as $c) { add(); } }', null];
		yield 'switch' => ['switch ($this->a) { case 1: add(); }', null];
		yield 'local' => ['if ($a) { add(); }', null];
		yield 'not in the body' => ['', null];
	}

	/**
	 * @param list<string>|null $expected
	 *
	 * @dataProvider bodyProvider
	 */
	public function testTerms(string $body, ?array $expected): void
	{
		$nodes = (new ParserFactory())->createForHostVersion()->parse("<?php function f() { $body } add();") ?? [];
		$function = $nodes[0];
		self::assertInstanceOf(Function_::class, $function);
		$call = (new NodeFinder())->findFirst(
			$nodes,
			static fn (Node $node): bool => $node instanceof FuncCall
				&& $node->name instanceof Name
				&& $node->name->toString() === 'add',
		);
		self::assertInstanceOf(FuncCall::class, $call);

		self::assertSame($expected, EnclosingConditions::of($function, $call));
	}

}
