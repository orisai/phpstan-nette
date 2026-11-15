<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use function strtolower;

// The block renders a block-existence check guards: `{ifset #name}`, `{elseifset #name}`, `n:ifset="#name"`
// and `{if hasBlock(name)}` compile to an `if` whose condition (or one of its `&&` operands) asks
// `$this->hasBlock('name')`; a `$this->renderBlock('name', …)` inside that branch runs only when the block exists.
final class GuardedBlockScanner
{

	/**
	 * @param array<Node> $stmts
	 * @return array<string, array<int, true>> block name => lines of the guarded renders
	 */
	public function scan(array $stmts): array
	{
		$guarded = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, If_::class) as $if) {
			$this->collect($if->cond, $if->stmts, $guarded);
			foreach ($if->elseifs as $elseif) {
				$this->collect($elseif->cond, $elseif->stmts, $guarded);
			}
		}

		return $guarded;
	}

	/**
	 * @param array<Stmt> $body
	 * @param array<string, array<int, true>> $guarded
	 */
	private function collect(Expr $condition, array $body, array &$guarded): void
	{
		$names = [];
		foreach (self::conjuncts($condition) as $operand) {
			$name = self::checkedBlock($operand);
			if ($name !== null) {
				$names[$name] = true;
			}
		}

		if ($names === []) {
			return;
		}

		foreach ((new NodeFinder())->findInstanceOf($body, MethodCall::class) as $call) {
			$name = self::renderedBlock($call);
			if ($name !== null && isset($names[$name])) {
				$guarded[$name][$call->getStartLine()] = true;
			}
		}
	}

	/**
	 * @return list<Expr>
	 */
	private static function conjuncts(Expr $expr): array
	{
		if (!$expr instanceof BooleanAnd) {
			return [$expr];
		}

		$operands = [];
		foreach ([$expr->left, $expr->right] as $side) {
			foreach (self::conjuncts($side) as $operand) {
				$operands[] = $operand;
			}
		}

		return $operands;
	}

	private static function checkedBlock(Expr $expr): ?string
	{
		if ($expr instanceof MethodCall && self::isThis($expr->var) && self::named($expr->name, 'hasblock')) {
			return self::stringArg($expr->args[0] ?? null);
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof PropertyFetch
			&& self::named($expr->name->name, 'hasblock')
			&& isset($expr->args[0])
			&& $expr->args[0] instanceof Arg
			&& self::isThis($expr->args[0]->value)
		) {
			return self::stringArg($expr->args[1] ?? null);
		}

		return null;
	}

	private static function renderedBlock(MethodCall $call): ?string
	{
		return self::isThis($call->var) && self::named($call->name, 'renderblock')
			? self::stringArg($call->args[0] ?? null)
			: null;
	}

	/**
	 * @param Node|null $arg
	 */
	private static function stringArg($arg): ?string
	{
		return $arg instanceof Arg && $arg->value instanceof String_ ? $arg->value->value : null;
	}

	/**
	 * @param Node $name
	 */
	private static function named($name, string $lower): bool
	{
		return $name instanceof Identifier && strtolower($name->toString()) === $lower;
	}

	private static function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

}
