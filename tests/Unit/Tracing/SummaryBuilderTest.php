<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Tracing\Ir\Branch;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Jump;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Ir\Loop;
use OriPhpstan\Nette\Tracing\Ir\MagicCall;
use OriPhpstan\Nette\Tracing\Ir\Node;
use OriPhpstan\Nette\Tracing\Ir\TryNode;
use OriPhpstan\Nette\Tracing\Summary\MethodSummary;
use OriPhpstan\Nette\Tracing\Summary\SummaryBuilder;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;
use function str_repeat;
use function strlen;
use function substr;

final class SummaryBuilderTest extends BaseTestCase
{

	public function testStatementsAndCallsKeepSourceOrder(): void
	{
		self::assertSame(
			[
				'call $this->a()',
				'leaf $x = $this->a();',
				'call $this->b()',
				'call $this->c($this->b())',
				'leaf $this->c($this->b());',
			],
			self::program('$x = $this->a(); $this->c($this->b());'),
		);
	}

	public function testIfElseifElseArmsCarryTheirConditions(): void
	{
		self::assertSame(
			[
				'call $this->cond()',
				'leaf $this->cond();',
				'branch if',
				'  arm $this->cond()',
				'    leaf $a = 1;',
				'  arm $this->other()',
				'    test call $this->other()',
				'    test leaf $this->other();',
				'    leaf $b = 1;',
				'  arm else',
				'    leaf $c = 1;',
				'leaf $x;',
				'branch if',
				'  arm $x',
				'  arm else',
			],
			self::program(
				'if ($this->cond()) { $a = 1; } elseif ($this->other()) { $b = 1; } else { $c = 1; } if ($x) {}',
			),
		);
	}

	public function testSwitchCasesFallThroughUntilABreak(): void
	{
		self::assertSame(
			[
				'leaf $x;',
				'branch switch',
				'  arm $x == 1 (falls through)',
				'    leaf $a = 1;',
				'  arm $x == 2',
				'    leaf $b = 1;',
				'    jump break 1',
				'  arm else',
				'    leaf $c = 1;',
			],
			self::program('switch ($x) { case 1: $a = 1; case 2: $b = 1; break; default: $c = 1; }'),
		);
		self::assertSame(
			['leaf $x;', 'branch switch', '  arm $x == 1', '    leaf return;', '    jump return 1', '  arm else'],
			self::program('switch ($x) { case 1: return; }'),
		);
	}

	// A foreach header runs the iterator methods of an object it iterates, when its class declares them.
	public function testLoopsRunZeroOrMoreTimesAndDoAtLeastOnce(): void
	{
		self::assertSame(
			[
				'call $this->items()',
				'magic $this->items()->getIterator()',
				'magic $this->items()->rewind()',
				'magic $this->items()->valid()',
				'branch expression',
				'  arm else',
				'    magic $this->items()->current()',
				'    magic $this->items()->key()',
				'    magic $this->items()->next()',
				'  arm else',
				'leaf $this->items();',
				'loop',
				'  leaf $a = 1;',
				'  jump continue 2',
				'leaf $x;',
				'loop',
				'  leaf $b = 1;',
				'loop at least once',
				'  leaf $c = 1;',
				'  call $this->more()',
				'  leaf $this->more();',
				'call $this->init()',
				'leaf $this->init();',
				'leaf $i < 1;',
				'loop',
				'  leaf $d = 1;',
				'  call $this->step()',
			],
			self::program(
				'foreach ($this->items() as $i) { $a = 1; continue 2; } while ($x) { $b = 1; }'
				. ' do { $c = 1; } while ($this->more()); for ($this->init(); $i < 1; $this->step()) { $d = 1; }',
			),
		);
	}

	public function testTryBodiesCatchesAndFinallyAreKept(): void
	{
		self::assertSame(
			[
				'try',
				'  leaf $a = 1;',
				'catch',
				'  leaf $b = 1;',
				'  leaf throw $e;',
				'  jump throw 1',
				'finally',
				'  leaf $c = 1;',
			],
			self::program('try { $a = 1; } catch (\Exception $e) { $b = 1; throw $e; } finally { $c = 1; }'),
		);
	}

	public function testExitPointsEndTheProgramFlow(): void
	{
		self::assertSame(
			['leaf return 1;', 'jump return 1', 'leaf exit;', 'jump exit 1'],
			self::program('return 1; exit;'),
		);
	}

	// A match arm runs when the subject is identical to one of its conditions, which only the paths no earlier arm took
	// test; a match without default throws when no arm is taken.
	public function testOperandsThatMayNotRunAreBranches(): void
	{
		self::assertSame(
			[
				'call $this->a()',
				'branch expression',
				'  arm else',
				'    call $this->b()',
				'  arm else',
				'branch expression',
				'  arm else',
				'    call $this->c()',
				'  arm else',
				'    call $this->d()',
				'leaf $this->a() && $this->b() ? $this->c() : $this->d();',
				'call $this->e()',
				'branch match',
				'  arm $this->e() === 1',
				'    call $this->f()',
				'  arm else',
				'    jump throw 1',
				'leaf $x = match ($this->e()) {' . "\n" . '    1 => $this->f(),' . "\n" . '};',
			],
			self::program(
				'$this->a() && $this->b() ? $this->c() : $this->d(); $x = match ($this->e()) { 1 => $this->f() };',
			),
		);
	}

	// A nullsafe call runs only when its receiver is not null, and so does a call a nullsafe operator in its chain may
	// cut short; the arm says so for the hooks to decide.
	public function testNullsafeCallsMayNotRun(): void
	{
		self::assertSame(
			[
				'call $this->a()',
				'branch expression',
				'  arm $this->a() !== null',
				'    call $this->b()',
				'    call $this->a()?->c($this->b())',
				'  arm else',
				'leaf $this->a()?->c($this->b());',
				'branch expression',
				'  arm else',
				'    call $p?->q->d()',
				'  arm else',
				'leaf $p?->q->d();',
			],
			self::program('$this->a()?->c($this->b()); $p?->q->d();'),
		);
	}

	public function testClosuresAreSummarisedApartAndTheirCallsStillListed(): void
	{
		$summary = self::summary(
			'$f = function () { $this->inside(); }; $g = fn () => $this->arrow(); $this->outside();',
		);

		self::assertSame(
			[
				'leaf $f = function () {' . "\n" . '    $this->inside();' . "\n" . '};',
				'leaf $g = fn() => $this->arrow();',
				'call $this->outside()',
				'leaf $this->outside();',
			],
			self::render($summary->getProgram(), 0),
		);
		self::assertCount(2, $summary->getClosures());
		self::assertSame(
			['inside', 'arrow', 'outside'],
			array_map(
				static fn ($call): string => $call->name instanceof Identifier ? $call->name->toString() : '?',
				$summary->getAllCalls(),
			),
		);
		self::assertSame(
			['call $this->inside()', 'leaf $this->inside();'],
			self::render(SummaryBuilder::build($summary->getClosures()[0])->getProgram(), 0),
		);
	}

	public function testLeavesFlattenWithTheirConditionality(): void
	{
		$leaves = self::summary(
			'$a = 1; if ($x) { $b = 1; } try { $c = 1; } catch (\Exception $e) { $d = 1; } finally { $e = 1; }'
			. ' foreach ($l as $i) { $f = 1; } { $g = 1; }',
		)->getLeaves();

		self::assertSame(
			[
				'$a = 1; no',
				'$x; no',
				'$b = 1; yes',
				'$c = 1; no',
				'$d = 1; yes',
				'$e = 1; no',
				'$l; no',
				'$f = 1; yes',
				'$g = 1; no',
			],
			array_map(
				static fn (array $leaf): string => (new Standard())->prettyPrint(
					[$leaf[0]],
				) . ($leaf[1] ? ' yes' : ' no'),
				$leaves,
			),
		);
	}

	/**
	 * @return list<string>
	 */
	private static function program(string $body): array
	{
		return self::render(self::summary($body)->getProgram(), 0);
	}

	private static function summary(string $body): MethodSummary
	{
		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			'<?php class C { function m() { ' . $body . ' } }',
		);
		self::assertNotNull($stmts);
		$method = (new NodeFinder())->findFirstInstanceOf($stmts, ClassMethod::class);
		self::assertNotNull($method);

		return SummaryBuilder::build($method);
	}

	/**
	 * @param list<Node> $program
	 * @return list<string>
	 */
	private static function render(array $program, int $depth): array
	{
		$printer = new Standard();
		$indent = str_repeat('  ', $depth);
		$lines = [];
		foreach ($program as $node) {
			if ($node instanceof Leaf) {
				$lines[] = $indent . 'leaf ' . $printer->prettyPrint([$node->getStmt()]);
			} elseif ($node instanceof CallSite) {
				$lines[] = $indent . 'call ' . $printer->prettyPrintExpr($node->getCall());
			} elseif ($node instanceof MagicCall) {
				$lines[] = $indent . 'magic ' . $printer->prettyPrintExpr($node->getCall());
			} elseif ($node instanceof Jump) {
				$lines[] = $indent . 'jump ' . $node->getKind() . ' ' . $node->getLevels();
			} elseif ($node instanceof Branch) {
				$lines[] = $indent . 'branch ' . $node->getKind();
				foreach ($node->getArms() as $arm) {
					$condition = $arm->getCondition();
					$lines[] = $indent . '  arm ' . ($condition === null ? 'else' : $printer->prettyPrintExpr(
						$condition,
					))
						. ($arm->fallsThrough() ? ' (falls through)' : '');
					foreach (self::render($arm->getTest(), $depth + 2) as $line) {
						$lines[] = $indent . '    test ' . substr($line, strlen($indent) + 4);
					}

					foreach (self::render($arm->getBody(), $depth + 2) as $line) {
						$lines[] = $line;
					}
				}
			} elseif ($node instanceof Loop) {
				$lines[] = $indent . 'loop' . ($node->runsAtLeastOnce() ? ' at least once' : '');
				foreach (self::render($node->getBody(), $depth + 1) as $line) {
					$lines[] = $line;
				}
			} elseif ($node instanceof TryNode) {
				$lines[] = $indent . 'try';
				foreach (self::render($node->getBody(), $depth + 1) as $line) {
					$lines[] = $line;
				}

				foreach ($node->getCatches() as $catch) {
					$lines[] = $indent . 'catch';
					foreach (self::render($catch, $depth + 1) as $line) {
						$lines[] = $line;
					}
				}

				$finally = $node->getFinally();
				if ($finally !== null) {
					$lines[] = $indent . 'finally';
					foreach (self::render($finally, $depth + 1) as $line) {
						$lines[] = $line;
					}
				}
			}
		}

		return $lines;
	}

}
