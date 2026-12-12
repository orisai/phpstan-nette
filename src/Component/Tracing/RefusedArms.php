<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use function count;
use function get_class;
use function in_array;
use function is_array;

// The arms of a traced body every path the trace handed the condition of was refused on (AttachmentTraceHooks::
// assume()): an if, elseif or else arm, a ternary's arm, the right operand of `&&` and `||`, a match arm, and the rest of
// a statement list after an `assert()` or an if whose arms entered end the list; a condition is read as the core splits
// it (AssumedOutcomes), an outcome refused where the hook was handed it at least once and refused it every time, so an
// arm no path reached for another reason (a condition the trace decided, a spent budget) is no proof.
final class RefusedArms
{

	private Node $body;

	/** @var array<string, array{int, int, int, int}> */
	private array $outcomes;

	/**
	 * @param array<string, array{int, int, int, int}> $outcomes handed and refused true, handed and refused false
	 */
	public function __construct(Node $body, array $outcomes)
	{
		$this->body = $body;
		$this->outcomes = $outcomes;
	}

	public static function key(Expr $condition): string
	{
		return $condition->getStartFilePos() . ':' . $condition->getEndFilePos();
	}

	// Whether the node of the body lies in an arm the trace refused every path entering.
	public function holds(Node $node): bool
	{
		if ($this->outcomes === []) {
			return false;
		}

		$path = self::pathTo($this->body, $node);
		if ($path === null) {
			return false;
		}

		for ($at = 1; $at < count($path); $at++) {
			if ($this->refusedBetween($path, $at)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return non-empty-list<Node>|null
	 */
	private static function pathTo(Node $from, Node $node): ?array
	{
		$start = $node->getStartFilePos();
		$end = $node->getEndFilePos();
		$path = [$from];
		$current = $from;
		while (true) {
			if (
				$current !== $from
				&& get_class($current) === get_class($node)
				&& $current->getStartFilePos() === $start
				&& $current->getEndFilePos() === $end
			) {
				return $path;
			}

			$next = null;
			foreach (self::children($current) as $child) {
				if ($child->getStartFilePos() <= $start && $child->getEndFilePos() >= $end) {
					$next = $child;

					break;
				}
			}

			if ($next === null) {
				return null;
			}

			$path[] = $next;
			$current = $next;
		}
	}

	/**
	 * @return list<Node>
	 */
	private static function children(Node $node): array
	{
		$children = [];
		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$value = $node->$name;
			foreach (is_array($value) ? $value : [$value] as $child) {
				if ($child instanceof Node && $child->getStartFilePos() >= 0) {
					$children[] = $child;
				}
			}
		}

		return $children;
	}

	/**
	 * @param non-empty-list<Node> $path
	 */
	private function refusedBetween(array $path, int $at): bool
	{
		$parent = $path[$at - 1];
		$child = $path[$at];
		if ($child instanceof Stmt && $this->restRefused($parent, $child)) {
			return true;
		}

		if ($parent instanceof If_) {
			return in_array($child, $parent->stmts, true) && $this->refused($parent->cond, true);
		}

		if ($parent instanceof ElseIf_ && $at >= 2 && $path[$at - 2] instanceof If_) {
			$if = $path[$at - 2];

			return $this->beforeRefused($if, $parent)
				|| (in_array($child, $parent->stmts, true) && $this->refused($parent->cond, true));
		}

		if ($parent instanceof Else_ && $at >= 2 && $path[$at - 2] instanceof If_) {
			return $this->beforeRefused($path[$at - 2], null);
		}

		if ($parent instanceof Ternary) {
			if ($child === $parent->cond) {
				return false;
			}

			return $this->refused($parent->cond, $child === $parent->if);
		}

		if ($parent instanceof BooleanAnd || $parent instanceof LogicalAnd) {
			return $child === $parent->right && $this->refused($parent->left, true);
		}

		if ($parent instanceof BooleanOr || $parent instanceof LogicalOr) {
			return $child === $parent->right && $this->refused($parent->left, false);
		}

		if ($parent instanceof MatchArm && $at >= 2 && $path[$at - 2] instanceof Match_) {
			return $this->armRefused($path[$at - 2], $parent, $child);
		}

		return false;
	}

	// The if's condition and those of the elseifs before the one given (every one for null) refused false.
	private function beforeRefused(If_ $if, ?ElseIf_ $until): bool
	{
		if ($this->refused($if->cond, false)) {
			return true;
		}

		foreach ($if->elseifs as $elseif) {
			if ($elseif === $until) {
				return false;
			}

			if ($this->refused($elseif->cond, false)) {
				return true;
			}
		}

		return false;
	}

	// The core tests a match's arms in order, the default last: an arm runs where every earlier condition was false and
	// one of its own true.
	private function armRefused(Match_ $match, MatchArm $arm, Node $child): bool
	{
		$earlier = [];
		foreach ($match->arms as $candidate) {
			if ($candidate === $arm) {
				break;
			}

			foreach ($candidate->conds ?? [] as $cond) {
				$earlier[] = $cond;
			}
		}

		if ($arm->conds === null) {
			foreach ($match->arms as $candidate) {
				foreach ($candidate->conds ?? [] as $cond) {
					if ($this->armCondition($match, $cond, false)) {
						return true;
					}
				}
			}

			return false;
		}

		$refusedBefore = false;
		foreach ($earlier as $cond) {
			$refusedBefore = $refusedBefore || $this->armCondition($match, $cond, false);
		}

		if ($refusedBefore) {
			return true;
		}

		if ($child !== $arm->body) {
			return false;
		}

		foreach ($arm->conds as $cond) {
			if (!$this->armCondition($match, $cond, true)) {
				return false;
			}
		}

		return true;
	}

	// A match arm's `$subject === $cond`, which the core reads as `$cond` where the subject is `true`.
	private function armCondition(Match_ $match, Expr $cond, bool $outcome): bool
	{
		if ($outcome && self::boolLiteral($match->cond) === true) {
			return $this->refused($cond, true);
		}

		return $this->leafRefused($cond, $outcome);
	}

	// The rest of a list after an `assert()` refused true, or after an if each arm of which that does not end the list
	// was refused.
	private function restRefused(Node $parent, Stmt $child): bool
	{
		foreach ($parent->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$list = $parent->$name;
			if (!is_array($list) || !in_array($child, $list, true)) {
				continue;
			}

			foreach ($list as $earlier) {
				if ($earlier === $child) {
					return false;
				}

				$asserted = self::asserted($earlier);
				if ($asserted !== null && $this->refused($asserted, true)) {
					return true;
				}

				if ($earlier instanceof If_ && $this->passingRefused($earlier)) {
					return true;
				}
			}
		}

		return false;
	}

	private function passingRefused(If_ $if): bool
	{
		$passing = 0;
		if (!self::ends($if->stmts)) {
			$passing++;
			if (!$this->refused($if->cond, true)) {
				return false;
			}
		}

		foreach ($if->elseifs as $elseif) {
			if (self::ends($elseif->stmts)) {
				continue;
			}

			$passing++;
			if (!$this->beforeRefused($if, $elseif) && !$this->refused($elseif->cond, true)) {
				return false;
			}
		}

		if ($if->else === null || !self::ends($if->else->stmts)) {
			$passing++;
			if (!$this->beforeRefused($if, null)) {
				return false;
			}
		}

		return $passing > 0;
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private static function ends(array $stmts): bool
	{
		$last = $stmts === [] ? null : $stmts[count($stmts) - 1];

		return $last instanceof Return_
			|| $last instanceof Break_
			|| $last instanceof Continue_
			|| ($last instanceof Expression && ($last->expr instanceof Throw_ || $last->expr instanceof Exit_));
	}

	private static function asserted(Stmt $stmt): ?Expr
	{
		$expr = $stmt instanceof Expression ? $stmt->expr : null;
		if (
			!$expr instanceof FuncCall
			|| !$expr->name instanceof Name
			|| $expr->name->toLowerString() !== 'assert'
			|| $expr->isFirstClassCallable()
			|| !($expr->args[0] ?? null) instanceof Arg
			|| $expr->args[0]->unpack
		) {
			return null;
		}

		return $expr->args[0]->value;
	}

	// Every path entering code on the outcome of the condition was refused, the condition split as the core splits it.
	private function refused(Expr $condition, bool $outcome): bool
	{
		if ($condition instanceof BooleanNot) {
			return $this->refused($condition->expr, !$outcome);
		}

		$operand = self::comparedWithBool($condition, $outcome);
		if ($operand !== null) {
			return $this->refused($operand[0], $operand[1]);
		}

		if ($condition instanceof Isset_ && count($condition->vars) > 1) {
			return false;
		}

		$conjunction = $condition instanceof BooleanAnd || $condition instanceof LogicalAnd;
		if (!$conjunction && !$condition instanceof BooleanOr && !$condition instanceof LogicalOr) {
			return $this->leafRefused($condition, $outcome);
		}

		if ($conjunction === $outcome) {
			return $this->refused($condition->left, $outcome) || $this->refused($condition->right, $outcome);
		}

		return $this->refused($condition->left, $outcome)
			&& ($this->refused($condition->left, !$outcome) || $this->refused($condition->right, $outcome));
	}

	private function leafRefused(Expr $condition, bool $outcome): bool
	{
		$counts = $this->outcomes[self::key($condition)] ?? null;
		if ($counts === null) {
			return false;
		}

		[$handed, $refused] = $outcome ? [$counts[0], $counts[1]] : [$counts[2], $counts[3]];

		return $handed > 0 && $refused === $handed;
	}

	/**
	 * @return array{Expr, bool}|null
	 */
	private static function comparedWithBool(Expr $condition, bool $outcome): ?array
	{
		if (
			!$condition instanceof Equal
			&& !$condition instanceof NotEqual
			&& !$condition instanceof Identical
			&& !$condition instanceof NotIdentical
		) {
			return null;
		}

		$literal = self::boolLiteral($condition->left);
		$operand = $condition->right;
		if ($literal === null) {
			$literal = self::boolLiteral($condition->right);
			$operand = $condition->left;
		}

		if ($literal === null) {
			return null;
		}

		$negated = $condition instanceof NotEqual || $condition instanceof NotIdentical;
		$holds = $outcome !== $negated;
		if (($condition instanceof Identical || $condition instanceof NotIdentical) && !$holds) {
			return null;
		}

		return [$operand, $holds === $literal];
	}

	private static function boolLiteral(Expr $expr): ?bool
	{
		if (!$expr instanceof ConstFetch) {
			return null;
		}

		$name = $expr->name->toLowerString();
		if ($name === 'true') {
			return true;
		}

		return $name === 'false' ? false : null;
	}

}
