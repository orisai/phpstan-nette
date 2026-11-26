<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\DeadCode;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\StaticVar;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function array_keys;
use function is_string;
use function spl_object_id;
use function strncmp;

// The names of the variables a compiled template reads: every variable spelled by name outside a write target (an
// assignment, a foreach target, a destructuring, a parameter, a static, a catch), `$this` and Latte's own `$ʟ_*` locals
// left out. A variable named by an expression (`{$$name}`), get_defined_vars() and extract() read no name.
final class TemplateVariableReads extends NodeVisitorAbstract
{

	/** @var array<string, true> */
	private array $names = [];

	/** @var array<int, true> */
	private array $written = [];

	/**
	 * @param array<Node> $nodes
	 * @return list<string>
	 */
	public static function of(array $nodes): array
	{
		$visitor = new self();
		$traverser = new NodeTraverser();
		$traverser->addVisitor($visitor);
		$traverser->traverse($nodes);

		return array_keys($visitor->names);
	}

	public function enterNode(Node $node): ?Node
	{
		if ($node instanceof Assign || $node instanceof AssignRef) {
			$this->write($node->var);
		} elseif ($node instanceof Foreach_) {
			if ($node->keyVar !== null) {
				$this->write($node->keyVar);
			}

			$this->write($node->valueVar);
		} elseif ($node instanceof Param || $node instanceof StaticVar) {
			$this->write($node->var);
		} elseif ($node instanceof Catch_ && $node->var !== null) {
			$this->write($node->var);
		} elseif (
			$node instanceof Variable
			&& is_string($node->name)
			&& !isset($this->written[spl_object_id($node)])
			&& $node->name !== 'this'
			&& strncmp($node->name, 'ʟ_', 3) !== 0
		) {
			$this->names[$node->name] = true;
		}

		return null;
	}

	private function write(Expr $target): void
	{
		if ($target instanceof Variable) {
			$this->written[spl_object_id($target)] = true;

			return;
		}

		if (!$target instanceof List_ && !$target instanceof Array_) {
			return;
		}

		foreach ($target->items as $item) {
			if ($item !== null) {
				$this->write($item->value);
			}
		}
	}

}
