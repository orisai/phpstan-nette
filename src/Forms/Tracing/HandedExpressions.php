<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Trace\Summary\BodyNodes;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use function assert;
use function is_string;

/**
 * The locals and calls whose value a body stores in a property or an array or passes on, those of its closures aside.
 */
final class HandedExpressions
{

	/**
	 * @param array<Node> $nodes
	 * @return list<Variable|CallLike>
	 */
	public static function in(array $nodes): array
	{
		$values = [];
		foreach (BodyNodes::find(
			$nodes,
			static fn (Node $node): bool => $node instanceof Assign || $node instanceof ArrayItem || $node instanceof Arg,
		) as $holder) {
			if ($holder instanceof Assign && $holder->var instanceof Variable) {
				continue;
			}

			assert($holder instanceof Assign || $holder instanceof ArrayItem || $holder instanceof Arg);
			$value = $holder instanceof Assign ? $holder->expr : $holder->value;
			while ($value instanceof Assign) {
				$value = $value->expr;
			}

			if (
				$value instanceof CallLike
				|| ($value instanceof Variable && is_string($value->name) && $value->name !== 'this')
			) {
				$values[] = $value;
			}
		}

		return $values;
	}

	/**
	 * @return list<Variable|CallLike>
	 */
	public static function inStatement(Stmt $stmt): array
	{
		return $stmt instanceof Expression ? self::in([$stmt]) : [];
	}

	/**
	 * The local a trace keeps the result of a handed call in to the end of the body.
	 */
	public static function name(CallLike $call): string
	{
		return "\0handed:" . $call->getStartFilePos() . ':' . $call->getEndFilePos();
	}

}
