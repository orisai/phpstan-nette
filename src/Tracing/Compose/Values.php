<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use function is_array;
use function is_string;
use function strncmp;

// The objects an expression may evaluate to on a path, read off the locals of the body: a local holds what it was
// last assigned (a join holds what either path assigned), a call what its entered body returned unless the domain
// names the object, a field what was stored into it, `$this` the traced object or the receiver a foreign body runs
// on. What the core cannot read the domain answers.
final class Values
{

	/**
	 * @return array<string, true>
	 */
	public static function of(
		Expr $expr,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks,
		?string $assignedTo = null
	): array
	{
		if ($expr instanceof Variable) {
			if (!is_string($expr->name)) {
				return [];
			}

			return $expr->name === 'this'
				? self::thisOf($frame, $state)
				: $state->local($frame->activation(), $expr->name);
		}

		if ($expr instanceof Assign || $expr instanceof AssignRef) {
			return self::of(
				$expr->expr,
				$frame,
				$state,
				$hooks,
				$expr->var instanceof Variable && is_string($expr->var->name) ? $expr->var->name : null,
			);
		}

		if ($expr instanceof AssignOp\Coalesce || $expr instanceof Coalesce) {
			$left = $expr instanceof Coalesce ? $expr->left : $expr->var;
			$right = $expr instanceof Coalesce ? $expr->right : $expr->expr;

			return self::of($left, $frame, $state, $hooks, $assignedTo)
				+ self::of($right, $frame, $state, $hooks, $assignedTo);
		}

		if ($expr instanceof Ternary) {
			return self::of($expr->if ?? $expr->cond, $frame, $state, $hooks, $assignedTo)
				+ self::of($expr->else, $frame, $state, $hooks, $assignedTo);
		}

		if ($expr instanceof Match_) {
			$ids = [];
			foreach ($expr->arms as $arm) {
				$ids += self::of($arm->body, $frame, $state, $hooks, $assignedTo);
			}

			return $ids;
		}

		if ($expr instanceof CallLike) {
			$domain = $hooks->value($expr, $frame, $state, $assignedTo);

			return $domain === [] ? $state->local($frame->activation(), ValueId::result($expr)) : $domain;
		}

		if (
			(
				$expr instanceof PropertyFetch
				|| $expr instanceof NullsafePropertyFetch
			)
			&& $expr->name instanceof Identifier
		) {
			return self::field($expr, $frame, $state, $hooks) + $hooks->value($expr, $frame, $state, $assignedTo);
		}

		if ($expr instanceof ArrayDimFetch) {
			$array = $expr->var;
			while ($array instanceof ArrayDimFetch) {
				$array = $array->var;
			}

			return ($array instanceof PropertyFetch || $array instanceof NullsafePropertyFetch)
				&& $array->name instanceof Identifier
				? self::field($array, $frame, $state, $hooks) + $hooks->value($expr, $frame, $state, $assignedTo)
				: $hooks->value($expr, $frame, $state, $assignedTo);
		}

		return $hooks->value($expr, $frame, $state, $assignedTo);
	}

	/**
	 * @param PropertyFetch|NullsafePropertyFetch $fetch
	 * @return array<string, true>
	 */
	private static function field(Expr $fetch, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if (!$fetch->name instanceof Identifier) {
			return [];
		}

		$held = [];
		foreach (self::of($fetch->var, $frame, $state, $hooks) as $object => $_) {
			$held += $state->field($object, $fetch->name->toString());
		}

		return $held;
	}

	// Every object the given ones reach through the fields of the objects holding a traced value, themselves included.

	/**
	 * @param array<string, true> $ids
	 * @return array<string, true>
	 */
	public static function reachable(array $ids, PathState $state): array
	{
		if ($state->getHeap() === []) {
			return $ids;
		}

		$reached = $ids;
		$queue = $ids;
		while ($queue !== []) {
			$next = [];
			foreach ($queue as $object => $_) {
				foreach ($state->fields($object) as $held) {
					foreach ($held as $id => $__) {
						if (!isset($reached[$id])) {
							$reached[$id] = true;
							$next[$id] = true;
						}
					}
				}
			}

			$queue = $next;
		}

		return $reached;
	}

	/**
	 * @return array<string, true>
	 */
	public static function thisOf(Frame $frame, PathState $state): array
	{
		if ($frame->isFree()) {
			return [];
		}

		return $frame->isForeign() ? $state->local($frame->activation(), ValueId::THIS) : [ValueId::ENTRY => true];
	}

	// The locals a statement assigns, after the domain read it: an assignment replaces what a local held, a list,
	// `unset`, `static` or `global` leave it holding nothing traced, and a `return` gives the body's returned value.
	// The results of the statement's calls are consumed.
	public static function assigned(Stmt $stmt, Frame $frame, PathState $state, TraceHooks $hooks): PathState
	{
		$activation = $frame->activation();
		if ($stmt instanceof Expression || $stmt instanceof Return_) {
			if ($stmt->expr !== null) {
				$state = self::assignments($stmt->expr, $frame, $state, $hooks);
			}

			if ($stmt instanceof Return_) {
				$state = $state->withLocal(
					$activation,
					ValueId::RETURNED,
					$stmt->expr === null ? [] : self::of($stmt->expr, $frame, $state, $hooks),
				);
			}
		} elseif ($stmt instanceof Unset_) {
			foreach ($stmt->vars as $var) {
				$state = self::cleared($var, $activation, $state);
			}
		} elseif ($stmt instanceof Static_) {
			foreach ($stmt->vars as $var) {
				$state = self::cleared($var->var, $activation, $state);
			}
		} elseif ($stmt instanceof Global_) {
			foreach ($stmt->vars as $var) {
				$state = self::cleared($var, $activation, $state);
			}
		}

		foreach ($state->locals($activation) as $name => $_) {
			if (strncmp($name, "\0call:", 6) === 0) {
				$state = $state->withLocal($activation, $name, []);
			}
		}

		return $state;
	}

	private static function assignments(Node $node, Frame $frame, PathState $state, TraceHooks $hooks): PathState
	{
		if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Stmt\ClassLike) {
			return $state;
		}

		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$state = self::assignments($child, $frame, $state, $hooks);
				}
			}
		}

		if (!$node instanceof Assign && !$node instanceof AssignRef && !$node instanceof AssignOp) {
			return $state;
		}

		$target = $node->var;
		if ($target instanceof List_ || $target instanceof Expr\Array_) {
			return self::cleared($target, $frame->activation(), $state);
		}

		$field = $target;
		while ($field instanceof ArrayDimFetch) {
			$field = $field->var;
		}

		if ($field instanceof PropertyFetch && $field->name instanceof Identifier) {
			$stored = self::of($node, $frame, $state, $hooks);
			if ($stored === []) {
				return $state;
			}

			foreach (self::of($field->var, $frame, $state, $hooks) as $object => $_) {
				if (ValueId::isAllocation($object)) {
					$state = $state->withField($object, $field->name->toString(), $stored);
				}
			}

			return $state;
		}

		if (!$target instanceof Variable || !is_string($target->name)) {
			return $state;
		}

		if ($node instanceof AssignOp && !$node instanceof AssignOp\Coalesce) {
			return $state->withLocal($frame->activation(), $target->name, []);
		}

		return $state->withLocal(
			$frame->activation(),
			$target->name,
			self::of($node, $frame, $state, $hooks),
		);
	}

	private static function cleared(Node $target, string $activation, PathState $state): PathState
	{
		if ($target instanceof Variable) {
			return is_string($target->name) ? $state->withLocal($activation, $target->name, []) : $state;
		}

		if ($target instanceof List_ || $target instanceof Expr\Array_) {
			foreach ($target->items as $item) {
				if ($item !== null) {
					$state = self::cleared($item->value, $activation, $state);
				}
			}
		}

		return $state;
	}

}
