<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\AttachmentFlow;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function spl_object_id;

final class AttachmentFlowTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{string, list<array{string, string|null}>}>
	 */
	public static function provideBodies(): iterable
	{
		$attached = [AttachmentFlow::ATTACHED, null];
		$fresh = [AttachmentFlow::FRESH, 'foo'];
		$open = [AttachmentFlow::OPEN, null];
		$none = ['none', null];

		yield 'an arrow function keeps an attached capture' => [
			'$c = new Foo(); $this->addComponent($c, "c"); $f = fn ($p) => $c->render() . $p->render();',
			[$attached, $open],
		];

		yield 'a closure opens a fresh capture and ignores an unknown one' => [
			'$c = new Foo(); $f = function () use ($c, $unknown) {}; $c->render();',
			[$open],
		];

		yield 'an attach of an assignment' => [
			'$this->addComponent($c = new Foo(), "c"); $c->render();',
			[$attached],
		];

		yield 'a dynamic method name and setParent() open the receiver' => [
			'$c = new Foo(); $c->{$m}(); $c->render(); $d = new Foo(); $d->setParent(null); $d->render();',
			[$open, $open],
		];

		yield 'a coalescing assignment keeps the fact both ways agree on' => [
			'$c = new Foo(); $x ??= 1; $c->render();',
			[$fresh],
		];

		yield 'a ternary and a boolean operator' => [
			'$c = new Foo(); $x = $a ? $b : $d; $y = $a && $b; $z = $a ?: $b; $c->render();',
			[$fresh],
		];

		yield 'an elseif' => [
			'if ($a) { $c = new Foo(); } elseif ($b) { $c = new Foo(); } else { $c = new Foo(); } $c->render();',
			[$fresh],
		];

		yield 'an unset' => [
			'$c = new Foo(); $d = new Foo(); unset($c, $x->y); $c->render(); $d->render();',
			[$open, $fresh],
		];

		yield 'a block' => [
			'{ $c = new Foo(); } $c->render();',
			[$fresh],
		];

		yield 'a loop opens what it mentions, a render after a break is not reached' => [
			'$c = new Foo(); while ($a) { break; $c->render(); } $d = new Foo(); while ($a) { $d->render(); continue; }',
			[$none, $open],
		];

		yield 'a try opens what it mentions' => [
			'$c = new Foo(); $d = new Foo(); try { $c->render(); } catch (Throwable $e) { $c = 1; } $d->render();',
			[$open, $fresh],
		];

		yield 'a list assignment' => [
			'$c = new Foo(); [$c, $d] = $xs; $c->render();',
			[$open],
		];

		yield 'a declaration in a loop' => [
			'$c = new Foo(); while ($a) { function inner() { $c = 1; } } $c->render();',
			[$fresh],
		];

		yield 'a by-reference closure use' => [
			'$c = new Foo(); $f = function () use (&$c) {}; $c->render();',
			[$open],
		];

		yield 'a by-reference array item' => [
			'$c = new Foo(); $a = [&$c]; $c->render();',
			[$open],
		];

		yield 'a by-reference foreach' => [
			'$c = new Foo(); foreach ($xs as &$c) {} $c->render();',
			[$open],
		];

		yield 'a global' => [
			'global $c; $c = new Foo(); $c->render();',
			[$open],
		];

		yield 'a static variable' => [
			'static $c; $c = new Foo(); $c->render();',
			[$open],
		];
	}

	/**
	 * @param list<array{string, string|null}> $expected
	 *
	 * @dataProvider provideBodies
	 */
	public function testARenderedVariableHoldsWhatEveryPathBeforeLeavesIt(string $body, array $expected): void
	{
		$function = $this->function($body);

		self::assertSame($expected, $this->renderFacts($function, AttachmentFlow::of($function->stmts)));
	}

	/**
	 * @requires PHP >= 8.0
	 */
	public function testAMatchOpensWhatItMentions(): void
	{
		$function = $this->function('$c = new Foo(); $x = match ($a) { 1 => $c, default => 2 }; $c->render();');

		self::assertSame(
			[[AttachmentFlow::OPEN, null]],
			$this->renderFacts($function, AttachmentFlow::of($function->stmts)),
		);
	}

	public function testABodyReadingItsVariablesByNameHasNoFacts(): void
	{
		$function = $this->function('$c = new Foo(); $this->addComponent($c, "c"); $c->render(); compact("c");');

		self::assertSame([], AttachmentFlow::of($function->stmts)->renders());
	}

	private function function(string $body): Function_
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);

		$function = (new NodeFinder())->findFirstInstanceOf(
			$parser->parseString("<?php function f() { $body }"),
			Function_::class,
		);
		self::assertNotNull($function);

		return $function;
	}

	/**
	 * @return list<array{string, string|null}>
	 */
	private function renderFacts(Function_ $function, AttachmentFlow $flow): array
	{
		$facts = [];
		foreach ((new NodeFinder())->findInstanceOf($function->stmts, MethodCall::class) as $call) {
			if (!$call->name instanceof Identifier || $call->name->toString() !== 'render') {
				continue;
			}

			$facts[] = $flow->renders()[spl_object_id($call->var)] ?? ['none', null];
		}

		return $facts;
	}

}
