<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ReturnedObjectCalls;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function assert;

final class ReturnedObjectCallsTest extends BaseTestCase
{

	private const METHODS = ['setparameters' => 0];

	/**
	 * @return iterable<string, array{string, list<array{string, bool}>|null}>
	 */
	public static function provideBodies(): iterable
	{
		yield 'discarded' => ['$grid->locate();', []];
		yield 'chained' => ["\$grid->locate()->setParameters('a');", [['a', false]]];
		yield 'chained twice' => ["\$grid->locate()->setParameters('a')->setParameters('b');", null];
		yield 'chained other' => ["\$grid->locate()->other()->setParameters('a');", null];
		yield 'chained without argument' => ['$grid->locate()->setParameters();', []];
		yield 'returned' => ['return $grid->locate();', null];
		yield 'argument' => ['use_it($grid->locate());', null];
		yield 'local' => ["\$d = \$grid->locate();\n\$d->other();\n\$d->setParameters('a');", [['a', false]]];
		yield 'local in a branch' => [
			"\$d = \$grid->locate();\nif (\$x) {\n\t\$d->setParameters('a');\n}",
			[['a', true]],
		];

		yield 'local after a return' => [
			"\$d = \$grid->locate();\nif (\$x) {\n\treturn;\n}\n\$d->setParameters('a');",
			[['a', true]],
		];

		yield 'local before' => ["\$d->setParameters('a');\n\$d = \$grid->locate();", [['a', true]]];
		yield 'local chained' => ["\$d = \$grid->locate();\n\$d->other()->setParameters('a');", null];
		yield 'local chained parameters' => ["\$d = \$grid->locate();\n\$d->setParameters('a')->setParameters('b');", null];
		yield 'local call result kept' => ["\$d = \$grid->locate();\n\$r = \$d->setParameters('a');", null];
		yield 'local call result read' => ["\$d = \$grid->locate();\nif (\$d->other()) {\n}", null];
		yield 'local passed' => ["\$d = \$grid->locate();\nuse_it(\$d);", null];
		yield 'local reassigned' => ["\$d = \$grid->locate();\n\$d = null;", null];
		yield 'local captured' => ["\$d = \$grid->locate();\n\$f = function () use (\$d) {};", null];
		yield 'local compacted' => ["\$d = \$grid->locate();\n\$all = compact('e');", null];
		yield 'local variable variable' => ["\$d = \$grid->locate();\n\$\$name = 1;", null];
		yield 'chained then held' => ["\$d = \$grid->locate()->setParameters('a');", null];
		yield 'property' => ['$this->d = $grid->locate();', null];
	}

	/**
	 * @param list<array{string, bool}>|null $expected
	 *
	 * @dataProvider provideBodies
	 */
	public function testTheArgumentsOfTheCallsOnTheReturnedObject(string $code, ?array $expected): void
	{
		[$call, $stmt, $body] = self::parse($code);

		self::assertSame(
			$expected,
			self::described((new ReturnedObjectCalls())->of($call, $stmt, $body, self::METHODS)),
		);
	}

	public function testNoMethodsReadNothing(): void
	{
		[$call, $stmt, $body] = self::parse('return $grid->locate();');

		self::assertSame([], (new ReturnedObjectCalls())->of($call, $stmt, $body, []));
		self::assertSame([], (new ReturnedObjectCalls())->of($call, null, $body, []));
	}

	public function testACallOutsideAStatementMayBeCalledElsewhere(): void
	{
		[$call, , $body] = self::parse('$grid->locate();');

		self::assertNull((new ReturnedObjectCalls())->of($call, null, $body, self::METHODS));
	}

	public function testAnArrowFunctionHoldsNoLocal(): void
	{
		$nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			"<?php\n\$f = fn () => \$d = \$grid->locate();",
		);
		assert($nodes !== null);
		$finder = new NodeFinder();
		$body = $finder->findFirstInstanceOf($nodes, Node\Expr\ArrowFunction::class);
		$call = $finder->findFirst($nodes, static fn (Node $node): bool => $node instanceof MethodCall
			&& $node->name instanceof Node\Identifier && $node->name->toString() === 'locate');
		assert($body instanceof Node\Expr\ArrowFunction && $call instanceof MethodCall);
		$stmt = $body->getStmts()[0];

		self::assertNull((new ReturnedObjectCalls())->of($call, $stmt, $body, self::METHODS));
	}

	/**
	 * @return array{MethodCall, Stmt, Function_}
	 */
	private static function parse(string $code): array
	{
		$nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			"<?php\nfunction body() {\n" . $code . "\n}",
		);
		assert($nodes !== null);
		$body = $nodes[0];
		assert($body instanceof Function_);
		$call = (new NodeFinder())->findFirst($body, static fn (Node $node): bool => $node instanceof MethodCall
			&& $node->name instanceof Node\Identifier && $node->name->toString() === 'locate');
		assert($call instanceof MethodCall);
		foreach ($body->stmts as $stmt) {
			if ((new NodeFinder())->findFirst($stmt, static fn (Node $node): bool => $node === $call) !== null) {
				return [$call, $stmt, $body];
			}
		}

		self::fail('The call is in no statement.');
	}

	/**
	 * @param list<array{Node\Expr, bool}>|null $arguments
	 * @return list<array{string, bool}>|null
	 */
	private static function described(?array $arguments): ?array
	{
		if ($arguments === null) {
			return null;
		}

		$described = [];
		foreach ($arguments as [$argument, $maybe]) {
			assert($argument instanceof String_);
			$described[] = [$argument->value, $maybe];
		}

		return $described;
	}

}
