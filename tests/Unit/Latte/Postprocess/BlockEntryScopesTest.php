<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Postprocess\BlockEntryScopes;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;
use function implode;
use function ksort;
use function sort;

final class BlockEntryScopesTest extends BaseTestCase
{

	private const RENDER = '$this->renderBlock("b", get_defined_vars());';

	/**
	 * @dataProvider provideWays
	 */
	public function testTheVariablesOfThePlace(string $main, string $expected): void
	{
		self::assertSame($expected, $this->entries($main, ['blockB' => ''])['blockB']);
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideWays(): iterable
	{
		$render = self::RENDER;

		yield 'nothing assigned' => [$render, ''];
		yield 'assigned before' => ['$x = 1; ' . $render . ' $y = 1;', 'x'];
		yield 'by the args too' => ['$x = 1; $this->renderBlock("b", ["z" => 1] + get_defined_vars(), "html");', 'x z'];
		yield 'no scope handed' => ['$x = 1; $this->renderBlock("b", [], null, "snippet");', ''];
		yield 'an internal variable' => ["\$\u{29F}_tmp = 1; " . $render, ''];
		yield 'an array, a list, a reference' => ['$a["k"] = 1; [$b, [, $c]] = f(); $d = &$e; ' . $render, 'a b c d'];
		yield 'inside an expression' => ['echo f($x = 1); ' . $render, 'x'];
		yield 'a default' => ['extract(["x" => 1], EXTR_SKIP); $y ??= 1; ' . $render, 'x y'];
		yield 'unset' => ['$x = 1; $y = 1; unset($x, $y->a); ' . $render, 'y'];
		yield 'one branch' => ['if (f()) { $x = 1; } ' . $render, 'x?'];
		yield 'every branch' => ['if (f()) { $x = 1; } elseif (g()) { $x = 2; } else { $x = 3; $y = 1; } ' . $render, 'x y?'];
		yield 'a branch that leaves' => ['if (f()) { return; } else { $x = 1; } ' . $render, 'x'];
		yield 'a thrown branch' => ['if (f()) { throw new E; } else { $x = 1; } ' . $render, 'x'];
		yield 'after a return' => ['$x = 1; ' . $render . ' return; $y = 1; ' . $render, 'x'];
		yield 'inside a loop' => ['foreach ($l as $k => $v) { ' . $render . ' $x = 1; }', 'k v x?'];
		yield 'after a loop' => ['foreach ($l as $v) { $x = 1; } ' . $render, 'v? x?'];
		yield 'a while' => ['while ($x = f()) { $y = 1; } ' . $render, 'x y?'];
		yield 'a for' => ['for ($i = 0; $i < 2; $i++) { ' . $render . ' }', 'i'];
		yield 'a switch' => ['switch (f()) { case 1: $x = 1; break; default: ' . $render . ' }', 'x?'];
		yield 'a try' => ['try { $x = 1; } finally { $y = 1; } ' . $render, 'x y'];
		yield 'a caught try' => ['try { $x = 1; } catch (E $e) { $y = 1; } ' . $render, 'x? y?'];
		yield 'the right side of an and' => ['f() && ($x = 1); ' . $render, 'x?'];
		yield 'a ternary' => ['f() ? $x = 1 : null; ' . $render, 'x?'];
		yield 'a match' => ['match (f()) { 1 => $x = 1, default => 2 }; ' . $render, 'x?'];
		yield 'a closure' => ['$f = function () { $x = 1; }; $g = fn () => $y = 1; ' . $render, 'f g'];
		yield 'a filtered block' => ['$x = 1; (function () { $y = 1; ' . $render . ' })(get_defined_vars());', 'x y'];
		yield 'several places' => ['$x = 1; ' . $render . ' $y = 1; ' . $render, 'x y?'];
		yield 'a computed name' => ['$x = 1; $this->renderBlock($n, get_defined_vars());', 'x?'];
		yield 'a computed name of a declared block' => [
			'$x = 1; $this->addBlock($n = "b$i", "html", [[$this, "blockB"]], 0); $this->renderBlock($n, get_defined_vars());',
			'n x',
		];

		yield 'a computed name of a declared block, Latte 3' => [
			'$x = 1; $this->addBlock("b$i", "html", [$this->blockB(...)], 0); $this->renderBlock($n, get_defined_vars());',
			'x',
		];

		yield 'of another object' => ['$x = 1; $that->renderBlock("b", get_defined_vars());', ''];
	}

	public function testABlockHandsItsVariablesOn(): void
	{
		self::assertSame(
			['blockA' => 'x', 'blockB' => 'own x y', 'blockC' => ''],
			$this->entries(
				'$x = 1; $this->renderBlock("a", get_defined_vars());',
				['blockA' => '$y = 1; $this->renderBlock("b", get_defined_vars());', 'blockB' => '', 'blockC' => ''],
				['blockA' => ['own']],
			),
		);
	}

	public function testBlocksRenderingOneAnother(): void
	{
		self::assertSame(
			['blockA' => 'x y?', 'blockB' => 'x y'],
			$this->entries(
				'$x = 1; $this->renderBlock("a", get_defined_vars());',
				[
					'blockA' => '$y = 1; $this->renderBlock("b", get_defined_vars());',
					'blockB' => '$this->renderBlock("a", get_defined_vars());',
				],
			),
		);
	}

	public function testBlocksNothingRenders(): void
	{
		self::assertSame(
			['blockA' => '', 'blockB' => 'y', 'blockC' => '', 'blockD' => 'z?'],
			$this->entries('', [
				'blockA' => '$y = 1; $this->renderBlock("b", get_defined_vars());',
				'blockB' => '',
				'blockC' => '$z = 1; $this->renderBlock("d", get_defined_vars());',
				'blockD' => '$this->renderBlock("c", []); $this->renderBlock("d", []);',
			]),
		);
	}

	public function testALayoutRendersTheBlocks(): void
	{
		$main = '$x = 1; ' . self::RENDER;

		self::assertSame(['blockB' => ''], $this->entries($main, ['blockB' => ''], [], false));
		self::assertSame(['blockB' => 'x?'], $this->entries($main, ['blockB' => ''], [], null));
		self::assertSame(
			['blockB' => 'x?'],
			$this->entries($main, ['blockB' => ''], [], true, ['blockB', 'blockNone']),
		);
	}

	/**
	 * @dataProvider provideBlocks
	 */
	public function testTheBlocksOfAnEmbed(string $blocks): void
	{
		self::assertSame(
			['blockA' => '', 'blockB' => 'x', 'blockC' => ''],
			$this->entries(
				'$x = 1; $this->enterBlockLayer(1, get_defined_vars());',
				['blockA' => '', 'blockB' => '', 'blockC' => ''],
				[],
				true,
				[],
				$blocks,
			),
		);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideBlocks(): iterable
	{
		yield 'Latte 3' => ['const Blocks = [["a" => "blockA"], ["b" => "blockB"], "snippet" => ["c" => "blockC"]];'];
		yield 'Latte 2' => ['const BLOCKS = [0 => ["a" => "blockA"], 1 => ["b" => ["blockB", "html"]]]; const OTHER = 1;'];
	}

	/**
	 * @param array<string, string> $blocks
	 * @param array<string, array<int, string>> $ownParams
	 * @param list<string> $elsewhere
	 * @return array<string, string> the certain names, then the possible ones with a question mark
	 */
	private function entries(
		string $main,
		array $blocks,
		array $ownParams = [],
		?bool $isMainRun = true,
		array $elsewhere = [],
		string $constants = ''
	): array
	{
		$code = '<?php class T { ' . $constants . ' function main() { ' . $main . ' }';
		foreach ($blocks as $name => $body) {
			$code .= " function $name() { $body }";
		}

		$class = (new NodeFinder())->findFirstInstanceOf(
			(new ParserFactory())->createForNewestSupportedVersion()->parse($code . ' }') ?? [],
			Class_::class,
		);
		self::assertInstanceOf(Class_::class, $class);

		$described = [];
		foreach (
			BlockEntryScopes::of(
				$class,
				$class->getMethod('main')->stmts ?? [],
				$ownParams,
				$isMainRun,
				$elsewhere,
			) as $method => $entry
		) {
			$names = array_keys($entry['certain']);
			foreach (array_keys($entry['maybe']) as $name) {
				$names[] = $name . '?';
			}

			sort($names);
			$described[$method] = implode(' ', $names);
		}

		ksort($described);

		return $described;
	}

}
