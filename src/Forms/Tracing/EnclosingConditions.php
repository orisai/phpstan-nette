<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use function array_unique;
use function array_values;
use function count;
use function get_class;

/**
 * The conditions a body has to meet to run a call: the branches of the ifs around it and the ifs before it that leave
 * the body.
 */
final class EnclosingConditions
{

	private const CONDITIONAL = [
		Expr\BinaryOp\BooleanAnd::class => true,
		Expr\BinaryOp\BooleanOr::class => true,
		Expr\BinaryOp\Coalesce::class => true,
		Expr\BinaryOp\LogicalAnd::class => true,
		Expr\BinaryOp\LogicalOr::class => true,
		Expr\ArrowFunction::class => true,
		Expr\Closure::class => true,
		Expr\Match_::class => true,
		Expr\NullsafeMethodCall::class => true,
		Expr\Ternary::class => true,
	];

	private function __construct()
	{
	}

	/**
	 * @return list<string>|null the terms, normalised; null where something else decides (a loop, a switch, a value of another variable than `$this`)
	 */
	public static function of(FunctionLike $body, Expr $call): ?array
	{
		$terms = self::inList($body->getStmts() ?? [], $call);
		if ($terms === null) {
			return null;
		}

		$normalised = [];
		foreach ($terms as $term) {
			if (!$term->readsOnlyThis()) {
				return null;
			}

			$normalised[] = $term->normalised();
		}

		return array_values(array_unique($normalised));
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return list<ConditionTerm>|null
	 */
	private static function inList(array $stmts, Expr $call): ?array
	{
		$terms = [];
		foreach ($stmts as $stmt) {
			if (self::holds($stmt, $call)) {
				$inner = self::inStatement($stmt, $call);

				return $inner === null ? null : [...$terms, ...$inner];
			}

			if ($stmt instanceof If_ && self::leaves($stmt)) {
				$terms = [...$terms, ...ConditionTerm::termsOf($stmt->cond, true)];
			}
		}

		return null;
	}

	/**
	 * @return list<ConditionTerm>|null
	 */
	private static function inStatement(Stmt $stmt, Expr $call): ?array
	{
		if ($stmt instanceof Expression || $stmt instanceof Return_) {
			return self::runsAlways($stmt, $call) ? [] : null;
		}

		if (!$stmt instanceof If_) {
			return null;
		}

		if (self::holds($stmt->cond, $call)) {
			return self::runsAlways($stmt->cond, $call) ? [] : null;
		}

		$before = [];
		$branches = [[$stmt->cond, $stmt->stmts]];
		foreach ($stmt->elseifs as $elseif) {
			$branches[] = [$elseif->cond, $elseif->stmts];
		}

		foreach ($branches as [$cond, $stmts]) {
			$inner = self::inList($stmts, $call);
			if ($inner !== null) {
				return [...$before, ...ConditionTerm::termsOf($cond), ...$inner];
			}

			$before = [...$before, ...ConditionTerm::termsOf($cond, true)];
		}

		$inner = $stmt->else === null ? null : self::inList($stmt->else->stmts, $call);

		return $inner === null ? null : [...$before, ...$inner];
	}

	private static function leaves(If_ $if): bool
	{
		$last = $if->stmts === [] ? null : $if->stmts[count($if->stmts) - 1];

		return $if->elseifs === [] && $if->else === null && $last instanceof Return_;
	}

	private static function holds(Node $node, Node $call): bool
	{
		return $node->getStartFilePos() <= $call->getStartFilePos() && $node->getEndFilePos() >= $call->getEndFilePos();
	}

	/**
	 * Whether no operator or closure around the call in the statement decides whether it runs.
	 */
	private static function runsAlways(Node $statement, Expr $call): bool
	{
		return (new NodeFinder())->findFirst(
			$statement,
			static fn (Node $node): bool => isset(self::CONDITIONAL[get_class($node)])
				&& $node !== $call
				&& self::holds($node, $call),
		) === null;
	}

}
