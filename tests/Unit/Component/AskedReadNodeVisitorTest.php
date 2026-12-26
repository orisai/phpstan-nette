<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Shape\AskedReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ChildReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\TagReads;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function assert;

final class AskedReadNodeVisitorTest extends BaseTestCase
{

	/**
	 * @param list<string> $asked
	 *
	 * @dataProvider provideCode
	 */
	public function testAReadIsAskedByAnotherOfItsFunction(string $code, array $asked): void
	{
		self::assertSame($asked, self::askedIn($code));
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function provideCode(): iterable
	{
		yield 'one read' => ['$f["a"];', []];
		yield 'other names' => ['$f["a"]; $f->getComponent("b");', []];
		yield 'the same name' => [
			'$f["a"]; $f->getComponent("a"); $f["b"];',
			['$f["a"]', '$f->getComponent("a")'],
		];

		yield 'a number' => ['$f[0]; $f["0"];', ['$f[0]', '$f["0"]']];
		yield 'a part of a joined name' => ['$f["a-b"]; $f["b"]; $f["c"];', ['$f["a-b"]', '$f["b"]']];
		yield 'a name no literal' => ['$f["a"]; $f[$name];', ['$f["a"]', '$f[$name]']];
		yield 'one name no literal' => ['$f[$name];', []];
		yield 'a closure' => ['$f["a"]; function () use ($f) { $f["a"]; };', ['$f["a"]', '$f["a"]']];
		yield 'functions' => ['function g($f) { $f["a"]; } function h($f) { $f["a"]; }', []];
		yield 'code of the file after a function' => ['function g($f) { $f["a"]; } $f["a"];', ['$f["a"]', '$f["a"]']];
		yield 'methods' => [
			'class A { function a($f) { $f["a"]; } function b($f) { $f["a"]; $f["b"]; $f["b"]; } }',
			['$f["b"]', '$f["b"]'],
		];

		yield 'a class in a method' => [
			'class A { function a($f) { $f["a"]; new class { function b($f) { $f["b"]; } }; $f["a"]; } }',
			['$f["a"]', '$f["a"]'],
		];

		yield 'a call that is no tag' => ['A::tag("a"); A::tag("a"); $f["a"];', []];
		yield 'tags of a template' => [
			'class A { function a() { T::tag("a"); T::tag("b"); T::tag(); } function b($f) { $f["a"]; } }',
			['T::tag("a")', '$f["a"]'],
		];
	}

	/**
	 * @return list<string>
	 */
	private static function askedIn(string $code): array
	{
		$stmts = (new ParserFactory())->createForHostVersion()->parse('<?php ' . $code);
		assert($stmts !== null);
		$finder = new NodeFinder();
		foreach ($finder->findInstanceOf($stmts, StaticCall::class) as $call) {
			if ($call->class instanceof Node\Name && $call->class->toString() === 'T') {
				$call->setAttribute(TagReads::ATTRIBUTE, new TagReads([new Variable('f')], [], null, true));
			}
		}

		$traverser = new NodeTraverser();
		$traverser->addVisitor(new ChildReadNodeVisitor());
		$traverser->traverse($stmts);
		$asked = [];
		foreach ($finder->findInstanceOf($stmts, Expr::class) as $expr) {
			if ($expr->getAttribute(AskedReadNodeVisitor::ATTRIBUTE) === true) {
				$asked[] = (new Standard())->prettyPrintExpr($expr);
			}
		}

		return $asked;
	}

}
