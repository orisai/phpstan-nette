<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Ir\CallableCreation;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Summary\SummaryBuilder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use function is_string;
use function strncmp;

// The objects an expression may evaluate to on a path, read off the locals of the body: a local holds what it was
// last assigned (a join holds what either path assigned), a call what its entered body returned unless the domain
// names the object, a field what was stored into it, `$this` the traced object or the receiver a foreign body runs
// on. What the core cannot read the domain answers.
final class Values
{

	// A field of a callable whose body the trace reads holding what it captures by value or the object it is bound to,
	// and the field marking such a callable: code holding the callable can only run the body, so what it holds this way
	// is not reached through it.
	public const HELD = "\0held:";

	public const READABLE = "\0readable";

	// The names a local is one variable with (`$a = &$b`), kept as a local of its own.
	private const REFERENCE = "\0ref:";

	private const UNTRACKED = "\0untracked";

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

		if ($expr instanceof Expr\BinaryOp\Pipe) {
			return self::of(SummaryBuilder::piped($expr), $frame, $state, $hooks, $assignedTo);
		}

		if ($expr instanceof Expr\Clone_) {
			return self::allocations(self::of($expr->expr, $frame, $state, $hooks))
				+ $hooks->value($expr, $frame, $state, $assignedTo);
		}

		if (CallableCreation::creates($expr)) {
			return [ValueId::callable($frame->getFile(), $expr->getStartFilePos()) => true];
		}

		if (self::isNoObject($expr)) {
			return [];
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
			return self::field($expr, $frame, $state, $hooks)
				+ $state->local($frame->activation(), ValueId::result($expr))
				+ $hooks->value($expr, $frame, $state, $assignedTo);
		}

		if ($expr instanceof ArrayDimFetch) {
			$kept = self::keptItem($expr, $frame, $state, $hooks, $assignedTo);
			if ($kept !== null) {
				return $kept;
			}

			$array = $expr->var;
			while ($array instanceof ArrayDimFetch) {
				$array = $array->var;
			}

			// An offset of an object a property holds is what the object answers for it (a container's child), an item of
			// an array a property holds is what the property was written.
			$value = $hooks->value($expr, $frame, $state, $assignedTo);

			return $value === [] && ($array instanceof PropertyFetch || $array instanceof NullsafePropertyFetch)
				&& $array->name instanceof Identifier
				? self::field($array, $frame, $state, $hooks)
				: $value;
		}

		return $hooks->value($expr, $frame, $state, $assignedTo);
	}

	// A clone of an object whose fields the trace keeps holds what they hold (a clone is shallow), so it is followed as
	// that object.

	/**
	 * @param array<string, true> $ids
	 * @return array<string, true>
	 */
	public static function allocations(array $ids): array
	{
		$allocations = [];
		foreach ($ids as $id => $_) {
			if (ValueId::isAllocation($id)) {
				$allocations[$id] = true;
			}
		}

		return $allocations;
	}

	// An object whose fields the trace keeps besides a callable's: an allocation, or a domain's object its hooks say so of.
	public static function holdsFields(string $id, TraceHooks $hooks): bool
	{
		return ValueId::isAllocation($id) || (!ValueId::isCore($id) && $hooks->holdsFields($id));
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
				$fields = $state->fields($object);
				$sealed = isset($fields[self::READABLE]);
				foreach ($fields as $name => $held) {
					if ($name === self::READABLE || ($sealed && strncmp($name, self::HELD, 6) === 0)) {
						continue;
					}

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

	// What a local or a return holds of a value: the objects it may be, or an object the trace does not know where it
	// knows none and the value may be an object.

	/**
	 * @param array<string, true> $ids
	 * @return array<string, true>
	 */
	public static function stored(Expr $expr, array $ids): array
	{
		return $ids === [] && !self::isNoObject($expr) ? [ValueId::UNKNOWN => true] : $ids;
	}

	// A value that is never an object the hooks name: a scalar, an array, an operation's result.
	private static function isNoObject(Expr $expr): bool
	{
		return $expr instanceof Scalar
			|| ($expr instanceof Expr\BinaryOp && !$expr instanceof Coalesce)
			|| ($expr instanceof Expr\Cast && !$expr instanceof Expr\Cast\Object_)
			|| $expr instanceof Expr\Array_
			|| $expr instanceof Expr\ConstFetch
			|| $expr instanceof Expr\ClassConstFetch
			|| $expr instanceof Expr\Isset_
			|| $expr instanceof Expr\Empty_
			|| $expr instanceof Expr\Instanceof_
			|| $expr instanceof Expr\BooleanNot
			|| $expr instanceof Expr\UnaryMinus
			|| $expr instanceof Expr\UnaryPlus
			|| $expr instanceof Expr\BitwiseNot
			|| $expr instanceof Expr\PreInc
			|| $expr instanceof Expr\PreDec
			|| $expr instanceof Expr\PostInc
			|| $expr instanceof Expr\PostDec;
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
	public static function assigned(Leaf $leaf, Frame $frame, PathState $state, TraceHooks $hooks): PathState
	{
		$stmt = $leaf->getStmt();
		$activation = $frame->activation();
		if ($stmt instanceof Expression || $stmt instanceof Return_) {
			foreach ($leaf->getAssignments() as $assignment) {
				$state = self::assignment($assignment, $frame, $state, $hooks);
			}

			if ($stmt instanceof Return_) {
				$items = $stmt->expr === null ? null : self::items($stmt->expr, $frame, $state, $hooks);
				if ($items !== null) {
					$state = self::withItems(ValueId::RETURNED, $items, $activation, $state);
				}

				$state = $state->withLocal(
					$activation,
					ValueId::RETURNED,
					$stmt->expr === null ? [] : self::stored(
						$stmt->expr,
						self::of($stmt->expr, $frame, $state, $hooks),
					),
				);
			}
		} elseif ($stmt instanceof Unset_) {
			foreach ($stmt->vars as $var) {
				$state = self::cleared($var, $activation, $state);
			}
		} elseif ($stmt instanceof Static_) {
			foreach ($stmt->vars as $var) {
				$state = self::untracked($var->var, $activation, self::cleared($var->var, $activation, $state));
			}
		} elseif ($stmt instanceof Global_) {
			foreach ($stmt->vars as $var) {
				$state = self::untracked($var, $activation, self::cleared($var, $activation, $state));
			}
		}

		foreach ($state->locals($activation) as $name => $_) {
			if (strncmp($name, "\0call:", 6) === 0 || ArrayLocals::isOfResult($name)) {
				$state = $state->withLocal($activation, $name, []);
			}
		}

		return $state;
	}

	/**
	 * @param Assign|AssignRef|AssignOp $node
	 */
	private static function assignment(Expr $node, Frame $frame, PathState $state, TraceHooks $hooks): PathState
	{
		$target = $node->var;
		if ($target instanceof List_ || $target instanceof Expr\Array_) {
			$targets = $node instanceof Assign ? ArrayLocals::targets($target) : null;
			$items = $targets === null ? null : self::items($node->expr, $frame, $state, $hooks);
			if ($targets === null || $items === null) {
				return self::cleared($target, $frame->activation(), $state);
			}

			foreach ($targets as $key => $name) {
				$state = self::toLocal($name, $items[1][$key] ?? [], $frame, $state, $hooks);
			}

			return $state;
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
				if (self::holdsFields($object, $hooks)) {
					$state = $state->withField($object, $field->name->toString(), $stored);
				}
			}

			return $state;
		}

		if (!$target instanceof Variable || !is_string($target->name)) {
			return $state;
		}

		$activation = $frame->activation();
		if ($node instanceof AssignRef) {
			return self::referenced($target->name, $node->expr, $frame, $state, $hooks);
		}

		$ids = $node instanceof AssignOp && !$node instanceof AssignOp\Coalesce
			? []
			: self::stored($node->expr, self::of($node, $frame, $state, $hooks));
		if ($node instanceof Assign && ArrayLocals::isKept($frame->getNode(), $target->name)) {
			$state = self::withItems(
				$target->name,
				self::items($node->expr, $frame, $state, $hooks) ?? [[ArrayLocals::UNKEPT => true], []],
				$activation,
				$state,
			);
		}

		return self::toLocal($target->name, $ids, $frame, $state, $hooks);
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function toLocal(
		string $name,
		array $ids,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): PathState
	{
		$activation = $frame->activation();
		$state = $state->withLocal($activation, $name, $ids);
		foreach ($state->local($activation, self::REFERENCE . $name) as $alias => $_) {
			if ($alias === self::UNTRACKED) {
				$state = $ids === [] ? $state : $hooks->escaped($ids, $frame, $state);

				continue;
			}

			$state = $state->withLocal($activation, $alias, $state->local($activation, $alias) + $ids);
		}

		return $state;
	}

	// What a local of the body keeps of an array by a literal key (ArrayLocals): what was stored under the key, and what
	// the domain answers where the local may hold an array whose items are not kept.

	/**
	 * @return array<string, true>|null
	 */
	private static function keptItem(
		ArrayDimFetch $expr,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks,
		?string $assignedTo
	): ?array
	{
		$key = ArrayLocals::key($expr->dim);
		if (
			$key === null
			|| !$expr->var instanceof Variable
			|| !is_string($expr->var->name)
			|| !ArrayLocals::isKept($frame->getNode(), $expr->var->name)
		) {
			return null;
		}

		$activation = $frame->activation();
		$marker = $state->local($activation, ArrayLocals::marker($expr->var->name));
		if ($marker === []) {
			return null;
		}

		$held = $state->local($activation, ArrayLocals::item($expr->var->name, $key));

		return isset($marker[ArrayLocals::UNKEPT]) ? $held + $hooks->value($expr, $frame, $state, $assignedTo) : $held;
	}

	/**
	 * The items an array value keeps by key with its marker: of an array literal, of a local keeping them, of a call
	 * whose body returned such an array; null for any other value.
	 *
	 * @return array{array<string, true>, array<array-key, array<string, true>>}|null
	 */
	public static function items(Expr $expr, Frame $frame, PathState $state, TraceHooks $hooks): ?array
	{
		$literal = ArrayLocals::literal($expr);
		if ($literal !== null) {
			$items = [];
			foreach ($literal as $key => $value) {
				$items[(string) $key] = self::stored($value, self::of($value, $frame, $state, $hooks));
			}

			return [[ArrayLocals::KEPT => true], $items];
		}

		if ($expr instanceof Variable && is_string($expr->name)) {
			$name = ArrayLocals::isKept($frame->getNode(), $expr->name) ? $expr->name : null;
		} elseif ($expr instanceof CallLike) {
			$name = ValueId::result($expr);
		} else {
			return null;
		}

		return $name === null ? null : self::itemsOf($name, $frame->activation(), $state);
	}

	/**
	 * @return array{array<string, true>, array<array-key, array<string, true>>}|null
	 */
	public static function itemsOf(string $name, string $activation, PathState $state): ?array
	{
		$marker = $state->local($activation, ArrayLocals::marker($name));
		if ($marker === []) {
			return null;
		}

		$items = [];
		foreach ($state->locals($activation) as $local => $held) {
			if (ArrayLocals::isItemOf($local, $name)) {
				$items[ArrayLocals::itemKey($local, $name)] = $held;
			}
		}

		return [$marker, $items];
	}

	/**
	 * @param array{array<string, true>, array<array-key, array<string, true>>} $items
	 */
	public static function withItems(string $name, array $items, string $activation, PathState $state): PathState
	{
		foreach ($state->locals($activation) as $local => $_) {
			if (ArrayLocals::isItemOf($local, $name)) {
				$state = $state->withLocal($activation, $local, []);
			}
		}

		$state = $state->withLocal($activation, ArrayLocals::marker($name), $items[0]);
		foreach ($items[1] as $key => $held) {
			$state = $state->withLocal($activation, ArrayLocals::item($name, (string) $key), $held);
		}

		return $state;
	}

	// `$a = &$b`: the two names are one variable from here on, so what either is assigned the other may hold; a
	// reference to anything but a local (a property, an element) lets what the name is assigned out of sight.
	private static function referenced(
		string $name,
		Expr $referenced,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): PathState
	{
		$activation = $frame->activation();
		$state = self::unreferenced($name, $activation, $state)
			->withLocal($activation, $name, self::of($referenced, $frame, $state, $hooks));
		if (!$referenced instanceof Variable || !is_string($referenced->name) || $referenced->name === 'this') {
			return $state->withLocal($activation, self::REFERENCE . $name, [self::UNTRACKED => true]);
		}

		$group = $state->local($activation, self::REFERENCE . $referenced->name) + [$referenced->name => true];
		foreach ($group as $member => $_) {
			if ($member !== self::UNTRACKED) {
				$state = $state->withLocal(
					$activation,
					self::REFERENCE . $member,
					$state->local($activation, self::REFERENCE . $member) + [$name => true],
				);
			}
		}

		return $state->withLocal($activation, self::REFERENCE . $name, $group);
	}

	// A static or global variable is a reference to what outlives the body.
	private static function untracked(Node $target, string $activation, PathState $state): PathState
	{
		return $target instanceof Variable && is_string($target->name)
			? $state->withLocal($activation, self::REFERENCE . $target->name, [self::UNTRACKED => true])
			: $state;
	}

	private static function unreferenced(string $name, string $activation, PathState $state): PathState
	{
		foreach ($state->local($activation, self::REFERENCE . $name) as $member => $_) {
			$others = $state->local($activation, self::REFERENCE . $member);
			unset($others[$name]);
			$state = $state->withLocal($activation, self::REFERENCE . $member, $others);
		}

		return $state->withLocal($activation, self::REFERENCE . $name, []);
	}

	private static function cleared(Node $target, string $activation, PathState $state): PathState
	{
		if ($target instanceof Variable) {
			return is_string($target->name)
				? self::unreferenced($target->name, $activation, $state)->withLocal($activation, $target->name, [])
				: $state;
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
