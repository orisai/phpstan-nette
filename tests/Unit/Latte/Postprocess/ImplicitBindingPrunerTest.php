<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Postprocess\Eliminator\FormsMacroEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\IteratorEliminator;
use OriPhpstan\Nette\Latte\Postprocess\ImplicitBindingPruner;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\EliminatorRun;
use function array_keys;
use function sort;

final class ImplicitBindingPrunerTest extends BaseTestCase
{

	private const PLAIN_AND_WRAPPED_LOOPS = <<<'PHP'
		$iterations = 0;
		foreach ($items as $item) {
			echo $item;
			$iterations++;
		}
		$iterations = 0;
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($items, $ʟ_it ?? null) as $item) {
			$this->renderBlock('b', get_defined_vars(), 'html');
			$iterations++;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
PHP;

	public function testUnreadCountersAndIteratorAreDropped(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        foreach ($items as $item) {
            echo $item;
        }
        foreach ($items as $item) {
            $this->renderBlock('b', \get_defined_vars(), 'html');
        }
PHP), self::pruneLatte2(self::PLAIN_AND_WRAPPED_LOOPS));
	}

	public function testReadCounterKeepsEveryCounter(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterations = 0;
        foreach ($items as $item) {
            echo $item;
            $iterations++;
        }
        $iterations = 0;
        foreach ($items as $item) {
            $this->renderBlock('b', \get_defined_vars(), 'html');
            $iterations++;
        }
        echo $iterations;
PHP), self::pruneLatte2(self::PLAIN_AND_WRAPPED_LOOPS . "\necho \$iterations;"));
	}

	public function testUserCounterNextToTheLoopIsKept(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterations = 5;
        foreach ($items as $item) {
            echo $item;
        }
PHP), self::pruneLatte2(<<<'PHP'
		$iterations = 5;
		$iterations = 0;
		foreach ($items as $item) {
			echo $item;
			$iterations++;
		}
PHP));
	}

	public function testForeachElseKeepsItsIteratorAndDropsItsCounter(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterator = new \Latte\Runtime\CachingIterator([]);
        foreach ($items as $item) {
            echo $item;
        }
        if ($iterator->isEmpty()) {
            echo 'empty';
        }
PHP), self::pruneLatte2(<<<'PHP'
		$iterations = 0;
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($items, $ʟ_it ?? null) as $item) {
			echo $item;
			$iterations++;
		}
		if ($iterator->isEmpty()) {
			echo 'empty';
			$iterations++;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
PHP));
	}

	public function testOuterIteratorOverwrittenByTheInnerOneIsDropped(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        foreach ($groups as $group) {
            $iterator = new \Latte\Runtime\CachingIterator([]);
            foreach ($group as $item) {
                echo $iterator->counter;
            }
        }
PHP), self::pruneLatte2(<<<'PHP'
		$iterations = 0;
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($groups, $ʟ_it ?? null) as $group) {
			$iterations = 0;
			foreach ($iterator = $ʟ_it = new LR\CachingIterator($group, $ʟ_it ?? null) as $item) {
				echo $iterator->counter;
				$iterations++;
			}
			$iterator = $ʟ_it = $ʟ_it->getParent();
			$iterations++;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
PHP));
	}

	public function testOuterIteratorReadOnAPathAroundTheInnerLoopIsKept(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterator = new \Latte\Runtime\CachingIterator([]);
        foreach ($groups as $group) {
            if ($group) {
                $iterator = new \Latte\Runtime\CachingIterator([]);
                foreach ($group as $item) {
                    echo $iterator->counter;
                }
            }
            echo $iterator->counter;
        }
PHP), self::pruneLatte2(<<<'PHP'
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($groups, $ʟ_it ?? null) as $group) {
			if ($group) {
				foreach ($iterator = $ʟ_it = new LR\CachingIterator($group, $ʟ_it ?? null) as $item) {
					echo $iterator->counter;
				}
				$iterator = $ʟ_it = $ʟ_it->getParent();
			}
			echo $iterator->counter;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
PHP));
	}

	public function testIteratorReadInTheNextIterationAfterABreakIsKept(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterator = new \Latte\Runtime\CachingIterator([]);
        foreach ($groups as $group) {
            if ($group) {
                break;
            }
        }
        echo $iterator->counter;
PHP), self::pruneLatte2(<<<'PHP'
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($groups, $ʟ_it ?? null) as $group) {
			if ($group) {
				break;
			}
		}
		echo $iterator->counter;
PHP));
	}

	public function testUnreadFormBindingsKeepTheirValue(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        \OriPhpstan\Nette\Latte\Runtime\Helpers::form('f');
        echo \OriPhpstan\Nette\Latte\Runtime\Helpers::formField('x')->getControl();
        \OriPhpstan\Nette\Latte\Runtime\Helpers::formContainer('c');
        \OriPhpstan\Nette\Latte\Runtime\Helpers::formContainer($d);
        $form = $control['f'];
PHP), self::pruneLatte2(<<<'PHP'
		$form = $this->global->formsStack[] = $this->global->uiControl["f"];
		Nette\Bridges\FormsLatte\Runtime::initializeForm($form);
		echo end($this->global->formsStack)["x"]->getControl();
		$this->global->formsStack[] = $formContainer = end($this->global->formsStack)["c"];
		array_pop($this->global->formsStack);
		$formContainer = end($this->global->formsStack);
		$this->global->formsStack[] = $formContainer = is_object($ʟ_tmp = $d) ? $ʟ_tmp : end($this->global->formsStack)[$ʟ_tmp];
		array_pop($this->global->formsStack);
		$formContainer = end($this->global->formsStack);
		$form = $control['f'];
PHP));
	}

	public function testReadFormBindingsAreKept(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        \OriPhpstan\Nette\Latte\Runtime\Helpers::form('a');
        $form = \OriPhpstan\Nette\Latte\Runtime\Helpers::form('f');
        echo $form->getName();
        $formContainer = \OriPhpstan\Nette\Latte\Runtime\Helpers::formContainer('c');
        echo $formContainer->getName();
PHP), self::pruneLatte2(<<<'PHP'
		$form = $this->global->formsStack[] = $this->global->uiControl["a"];
		Nette\Bridges\FormsLatte\Runtime::initializeForm($form);
		$form = $this->global->formsStack[] = $this->global->uiControl["f"];
		Nette\Bridges\FormsLatte\Runtime::initializeForm($form);
		echo $form->getName();
		$this->global->formsStack[] = $formContainer = end($this->global->formsStack)["c"];
		echo $formContainer->getName();
		array_pop($this->global->formsStack);
		$formContainer = end($this->global->formsStack);
PHP));
	}

	public function testUnreadCompilerTemporaryLeavesItsValueInPlace(): void
	{
		self::assertSame(
			EliminatorRun::printed(<<<'PHP'
        echo \htmlspecialchars(\OriPhpstan\Nette\Latte\Runtime\Helpers::snippetId("item-{$id}"));
        $f = function () use ($name) {
            $ʟ_nm = $name;
            echo $name;
        };
        $g = function () {
            $ʟ_nm = 1;
            echo $ʟ_nm;
        };
PHP),
			EliminatorRun::applyPruned(EliminatorRun::template(<<<'PHP'
		echo \htmlspecialchars(\OriPhpstan\Nette\Latte\Runtime\Helpers::snippetId($ʟ_nm = "item-{$id}"));
		$f = function () use ($name) {
			$ʟ_nm = $name;
			echo $name;
		};
		$g = function () {
			$ʟ_nm = 1;
			echo $ʟ_nm;
		};
PHP)),
		);
	}

	public function testABindingACallChainStartsWithEndsTheOneBefore(): void
	{
		self::assertSame(
			EliminatorRun::printed(<<<'PHP'
        echo $a->b()->c();
        echo ($ʟ_t = $a->b())->c($ʟ_t->d);
        echo ($ʟ_t = $a->b())->e?->c();
        echo $ʟ_t->d();
        $a->b()->c();
PHP),
			EliminatorRun::applyPruned(EliminatorRun::template(<<<'PHP'
		echo ($ʟ_t = $a->b())->c();
		echo ($ʟ_t = $a->b())->c($ʟ_t->d);
		echo ($ʟ_t = $a->b())->e?->c();
		echo $ʟ_t->d();
		($ʟ_t = $a->b())->c();
PHP)),
		);
	}

	public function testCounterAClosureCapturesKeepsEveryCounter(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterations = 0;
        foreach ($items as $item) {
            echo $item;
            $iterations++;
        }
        $count = function () use ($iterations) {
            return $iterations;
        };
PHP), self::pruneLatte2(<<<'PHP'
		$iterations = 0;
		foreach ($items as $item) {
			echo $item;
			$iterations++;
		}
		$count = function () use ($iterations) {
			return $iterations;
		};
PHP));
	}

	/**
	 * Declarations nested in the body, a by-reference assignment, an arrow function and a break past every loop leave the
	 * unread counter and iterator prunable.
	 */
	public function testNestedDeclarationsAndBreaksBeyondTheLoopsDoNotKeepUnreadBindings(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $alias =& $items;
        foreach ($items as $item) {
            echo \array_map(fn($value) => $value, $item);
            if ($item === \null) {
                break 2;
            }
            $iterations++;
        }
        function helper(): void
        {
            echo 1;
        }
        interface Formatter
        {
            public function format(string $value): string;
        }
        echo new class
        {
        };
PHP), self::pruneLatte2(<<<'PHP'
		$alias = &$items;
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($items, $ʟ_it ?? null) as $item) {
			echo \array_map(fn ($value) => $value, $item);
			if ($item === null) {
				break 2;
			}
			$iterations++;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
		function helper(): void
		{
			echo 1;
		}
		interface Formatter
		{
			public function format(string $value): string;
		}
		echo new class {
		};
PHP));
	}

	public function testOpaqueFunctionKeepsEveryBinding(): void
	{
		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterations = 0;
        foreach ($items as $item) {
            echo $item;
            $iterations++;
        }
        \extract($vars);
PHP), self::pruneLatte2(<<<'PHP'
		$iterations = 0;
		foreach ($items as $item) {
			echo $item;
			$iterations++;
		}
		extract($vars);
PHP));
	}

	public function testEdgeManifestKeepsWhatTheIncludedBlockReads(): void
	{
		$stmts = EliminatorRun::eliminate(
			EliminatorRun::template(<<<'PHP'
		$iterations = 0;
		foreach ($iterator = $ʟ_it = new LR\CachingIterator($items, $ʟ_it ?? null) as $item) {
			\OriPhpstan\Nette\Latte\Runtime\Helpers::edgeScope('k', []);
			$this->renderBlock('b', get_defined_vars(), 'html');
			$iterations++;
		}
		$iterator = $ʟ_it = $ʟ_it->getParent();
PHP),
			new IteratorEliminator(EliminatorRun::family(ShapeFamily::LATTE_2)),
		);
		$anchor = (new NodeFinder())->findFirstInstanceOf($stmts, StaticCall::class);
		self::assertInstanceOf(StaticCall::class, $anchor);
		$anchor->setAttribute('latte.edgeManifest', ['iterator', 'iterations']);

		self::assertSame(EliminatorRun::printed(<<<'PHP'
        $iterations = 0;
        $iterator = new \Latte\Runtime\CachingIterator([]);
        foreach ($items as $item) {
            \OriPhpstan\Nette\Latte\Runtime\Helpers::edgeScope('k', []);
            $this->renderBlock('b', \get_defined_vars(), 'html');
            $iterations++;
        }
PHP), (new Standard())->prettyPrintFile((new ImplicitBindingPruner())->prune($stmts)));
	}

	public function testReadOnEntryIsWhatIsReadBeforeItIsAssigned(): void
	{
		$body = EliminatorRun::template(<<<'PHP'
		$assigned = 1;
		echo $assigned;
		echo $early;
		$early = 1;
		foreach ($items as $key => $item) {
			echo $key, $item, $carried;
			$carried = 1;
		}
		foreach ($items as $after) {
			echo 'x';
		}
		echo $after;
		foreach ($pairs as [$left, $right]) {
			echo $left;
		}
PHP);
		$read = array_keys(ImplicitBindingPruner::readOnEntry(self::body($body), []));
		sort($read);
		self::assertSame(['after', 'carried', 'early', 'items', 'left', 'pairs', 'right'], $read);

		$handing = EliminatorRun::template(<<<'PHP'
		$this->renderBlock('b', get_defined_vars(), 'html');
		$later = 1;
PHP);
		self::assertArrayHasKey(
			'later',
			ImplicitBindingPruner::readOnEntry(self::body($handing), ['later' => true]),
		);
	}

	/**
	 * @return array<Stmt>
	 */
	private static function body(string $template): array
	{
		$method = (new NodeFinder())->findFirstInstanceOf(EliminatorRun::eliminate($template), ClassMethod::class);
		self::assertInstanceOf(ClassMethod::class, $method);

		return $method->stmts ?? [];
	}

	private static function pruneLatte2(string $body): string
	{
		$family = EliminatorRun::family(ShapeFamily::LATTE_2);

		return EliminatorRun::applyPruned(
			EliminatorRun::template($body),
			new IteratorEliminator($family),
			new FormsMacroEliminator($family),
		);
	}

}
