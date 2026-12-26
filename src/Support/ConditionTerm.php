<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Name;
use PhpParser\PrettyPrinter\Standard;

/**
 * One operand all operands of a condition need: an expression that is truthy, or falsy where it is negated.
 */
final class ConditionTerm
{

	private static ?Standard $printer = null;

	private Expr $expr;

	private bool $negated;

	private function __construct(Expr $expr, bool $negated)
	{
		$this->expr = $expr;
		$this->negated = $negated;
	}

	/**
	 * @return non-empty-list<self> what holds where the condition holds, or does not hold where it is negated
	 */
	public static function termsOf(Expr $condition, bool $negated = false): array
	{
		if ($condition instanceof BooleanNot) {
			return self::termsOf($condition->expr, !$negated);
		}

		if (
			$negated
				? $condition instanceof BooleanOr || $condition instanceof LogicalOr
				: $condition instanceof BooleanAnd || $condition instanceof LogicalAnd
		) {
			return [...self::termsOf($condition->left, $negated), ...self::termsOf($condition->right, $negated)];
		}

		return [new self($condition, $negated)];
	}

	/**
	 * @return string the operand as the code writes it
	 */
	public function asWritten(): string
	{
		return $this->printed($this->expr);
	}

	/**
	 * @return string equal for operands that read the same: an object checked by its class reads as the object
	 */
	public function normalised(): string
	{
		return $this->printed(
			$this->expr instanceof Instanceof_ && $this->expr->class instanceof Name ? $this->expr->expr : $this->expr,
		);
	}

	private function printed(Expr $expr): string
	{
		self::$printer ??= new Standard();

		return self::$printer->prettyPrintExpr($this->negated ? new BooleanNot($expr) : $expr);
	}

}
