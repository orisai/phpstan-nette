<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Graph;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use function is_array;
use function spl_object_id;

// The nodes of a function body the registration recognizer reads, from one walk in NodeFinder's order (pre-order), with
// the nodes inside a closure or an arrow function (ClosureScope::innerNodeIds()).
final class FunctionNodes
{

	/** @var list<Assign> */
	public array $assigns = [];

	/** @var list<Assign|Foreach_> */
	public array $assignsAndForeaches = [];

	/** @var list<MethodCall> */
	public array $methodCalls = [];

	/** @var list<CallLike> */
	public array $callLikes = [];

	/** @var list<Return_> */
	public array $returns = [];

	/** @var array<int, true> */
	public array $innerIds = [];

	/**
	 * @param array<Node> $stmts
	 */
	public function __construct(array $stmts)
	{
		$this->walk($stmts, false);
	}

	/**
	 * @param array<mixed> $nodes
	 */
	private function walk(array $nodes, bool $inner): void
	{
		foreach ($nodes as $node) {
			if ($node instanceof Node) {
				$this->visit($node, $inner);
			}
		}
	}

	private function visit(Node $node, bool $inner): void
	{
		if ($inner) {
			$this->innerIds[spl_object_id($node)] = true;
		}

		if ($node instanceof Assign) {
			$this->assigns[] = $node;
			$this->assignsAndForeaches[] = $node;
		} elseif ($node instanceof Foreach_) {
			$this->assignsAndForeaches[] = $node;
		} elseif ($node instanceof Return_) {
			$this->returns[] = $node;
		}

		if ($node instanceof CallLike) {
			$this->callLikes[] = $node;
			if ($node instanceof MethodCall) {
				$this->methodCalls[] = $node;
			}
		}

		$inner = $inner || $node instanceof Closure || $node instanceof ArrowFunction;
		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			if ($sub instanceof Node) {
				$this->visit($sub, $inner);
			} elseif (is_array($sub)) {
				$this->walk($sub, $inner);
			}
		}
	}

}
