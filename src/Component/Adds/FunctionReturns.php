<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Return_;
use function in_array;
use function is_array;

/**
 * What the returns of a body give, read from its own statements (not those of a closure or a class declared inside).
 */
final class FunctionReturns
{

	private function __construct()
	{
	}

	/**
	 * Whether the body has returns and every one is `return $this;`.
	 *
	 * @return bool|null null for a function-like without a body
	 */
	public static function everyReturnsThis(FunctionLike $function): ?bool
	{
		$returns = self::returns($function);
		if ($returns === null) {
			return null;
		}

		foreach ($returns as $returned) {
			if ($returned === null || !self::isThis($returned)) {
				return false;
			}
		}

		return $returns !== [];
	}

	/**
	 * Whether no return of the body gives a component obtained from elsewhere: each is `$this`, a scalar, `null` or
	 * empty.
	 *
	 * @return bool|null null for a function-like without a body
	 */
	public static function returnsNothingElse(FunctionLike $function): ?bool
	{
		$returns = self::returns($function);
		if ($returns === null) {
			return null; // @codeCoverageIgnore asked only of a function-like with a body
		}

		foreach ($returns as $returned) {
			if ($returned !== null && !self::isThis($returned) && !self::isScalar($returned)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return list<Expr|null>|null
	 */
	private static function returns(FunctionLike $function): ?array
	{
		if ($function instanceof ArrowFunction) {
			return [$function->expr];
		}

		$stmts = $function->getStmts();
		if ($stmts === null) {
			return null;
		}

		$returns = [];
		self::collect($stmts, $returns);

		return $returns;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param list<Expr|null> $returns
	 */
	private static function collect(array $nodes, array &$returns): void
	{
		foreach ($nodes as $node) {
			if (!$node instanceof Node || $node instanceof FunctionLike || $node instanceof ClassLike) {
				continue;
			}

			if ($node instanceof Return_) {
				$returns[] = $node->expr;
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				self::collect(is_array($sub) ? $sub : [$sub], $returns);
			}
		}
	}

	private static function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	private static function isScalar(Expr $expr): bool
	{
		if ($expr instanceof UnaryMinus || $expr instanceof UnaryPlus) {
			$expr = $expr->expr;
		}

		return $expr instanceof Scalar
			|| (
				$expr instanceof ConstFetch
				&& in_array($expr->name->toLowerString(), ['true', 'false', 'null'], true)
			);
	}

}
