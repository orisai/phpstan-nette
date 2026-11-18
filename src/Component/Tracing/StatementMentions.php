<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use function in_array;
use function is_array;
use function is_string;
use function spl_object_id;
use function strtolower;

// Where a statement lets the objects its expressions name out of the trace's sight, read off its syntax: a value
// stored where no local or followed field holds it, captured by a closure, written through a reference, converted or
// thrown. A call's receiver and arguments are not among them: the trace enters, models or opens the call itself.
final class StatementMentions
{

	public const PROPERTY_STORE = 'property';

	public const DIMENSION_STORE = 'dimension';

	private const ALL_LOCALS = ['extract', 'get_defined_vars', 'func_get_args', 'func_get_arg', 'compact'];

	/** @var list<Expr> */
	private array $escaping = [];

	/** @var list<array{self::PROPERTY_STORE|self::DIMENSION_STORE, Expr, Expr}> */
	private array $stores = [];

	/** @var list<array{Closure|ArrowFunction, list<Variable>, CallLike|null}> */
	private array $captures = [];

	/** @var list<FuncCall> */
	private array $functionCalls = [];

	/** @var list<array{Expr, Expr}> */
	private array $magicFetches = [];

	/** @var array<string, true> */
	private array $poisoned = [];

	private bool $allLocals = false;

	/** @var array<int, true> */
	private array $conditional = [];

	private bool $calls = false;

	private function __construct()
	{
	}

	public static function of(Stmt $stmt): self
	{
		$read = new self();
		if ($stmt instanceof Expression) {
			$read->walk($stmt->expr, false, false);
		} elseif ($stmt instanceof Return_) {
			if ($stmt->expr !== null) {
				$read->walk($stmt->expr, false, false);
			}
		} elseif ($stmt instanceof Echo_) {
			foreach ($stmt->exprs as $expr) {
				$read->walk($expr, true, false);
			}
		} elseif ($stmt instanceof Unset_) {
			foreach ($stmt->vars as $var) {
				$read->walk($var, false, false);
			}
		} elseif ($stmt instanceof Static_) {
			foreach ($stmt->vars as $var) {
				$read->poison($var->var);
				if ($var->default !== null) {
					$read->walk($var->default, true, false);
				}
			}
		} elseif ($stmt instanceof Global_) {
			foreach ($stmt->vars as $var) {
				$read->poison($var);
			}
		} elseif (!$stmt instanceof ClassLike && !$stmt instanceof Stmt\Function_ && !$stmt instanceof Stmt\Nop) {
			foreach (self::children($stmt) as $sub) {
				if ($sub instanceof Expr) {
					$read->walk($sub, true, false);
				}
			}
		}

		return $read;
	}

	/**
	 * @return list<Expr>
	 */
	public function getEscaping(): array
	{
		return $this->escaping;
	}

	// A value stored into a property (the object's fetch, the value) or into an element (the dimension target, the
	// value): out of sight unless the trace keeps the field or the store attaches it.

	/**
	 * @return list<array{self::PROPERTY_STORE|self::DIMENSION_STORE, Expr, Expr}>
	 */
	public function getStores(): array
	{
		return $this->stores;
	}

	// The variables a closure captures, with the call it is passed to directly.

	/**
	 * @return list<array{Closure|ArrowFunction, list<Variable>, CallLike|null}>
	 */
	public function getCaptures(): array
	{
		return $this->captures;
	}

	// The named function calls whose arguments an internal function may keep.

	/**
	 * @return list<FuncCall>
	 */
	public function getFunctionCalls(): array
	{
		return $this->functionCalls;
	}

	// A property read or written on an object that may run a magic method on it: the object, the fetch.

	/**
	 * @return list<array{Expr, Expr}>
	 */
	public function getMagicFetches(): array
	{
		return $this->magicFetches;
	}

	/**
	 * @return array<string, true>
	 */
	public function getPoisoned(): array
	{
		return $this->poisoned;
	}

	// The statement may read or write any local: a variable variable, extract(), compact(), an include.
	public function reachesAllLocals(): bool
	{
		return $this->allLocals;
	}

	// An assignment the statement may skip: in a short-circuited operand, a ternary or match arm.
	public function isConditional(Node $assignment): bool
	{
		return isset($this->conditional[spl_object_id($assignment)]);
	}

	// The statement calls something other than a parent accessor, which may run code reaching a stored object.
	public function calls(): bool
	{
		return $this->calls;
	}

	private function walk(Node $node, bool $escape, bool $conditional, ?CallLike $call = null): void
	{
		if ($node instanceof Variable) {
			if (!is_string($node->name)) {
				$this->allLocals = true;
				$this->walk($node->name, true, $conditional);
			} elseif ($escape) {
				$this->escaping[] = $node;
			}

			return;
		}

		if ($node instanceof Closure || $node instanceof ArrowFunction) {
			$this->capture($node, $call);

			return;
		}

		if ($node instanceof ClassLike) {
			return;
		}

		if ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			$this->assignment($node, $escape, $conditional);

			return;
		}

		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			$this->noteCall($node);
			$this->walk($node->var, $node->isFirstClassCallable(), $conditional);
			$this->name($node->name, $conditional);
			$this->arguments($node, $conditional);
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof StaticCall) {
			$this->noteCall($node);
			if ($node->class instanceof Expr) {
				$this->walk($node->class, true, $conditional);
			}

			$this->name($node->name, $conditional);
			$this->arguments($node, $conditional);
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof FuncCall) {
			$this->calls = true;
			if ($node->name instanceof Name) {
				if (in_array(strtolower($node->name->toString()), self::ALL_LOCALS, true)) {
					$this->allLocals = true;
				}

				$this->functionCalls[] = $node;
			} else {
				$this->walk($node->name, true, $conditional);
			}

			$this->arguments($node, $conditional);
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof New_) {
			$this->calls = true;
			if ($node->class instanceof Expr) {
				$this->walk($node->class, true, $conditional);
			} elseif ($node->class instanceof ClassLike) {
				$this->calls = true;
			}

			$this->arguments($node, $conditional);
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof Include_ || $node instanceof Expr\Eval_) {
			$this->calls = true;
			$this->allLocals = true;
			$this->walk($node->expr, true, $conditional);

			return;
		}

		if ($node instanceof Ternary) {
			$this->walk($node->cond, false, $conditional);
			if ($node->if !== null) {
				$this->walk($node->if, $escape, true);
			}

			$this->walk($node->else, $escape, true);

			return;
		}

		if ($node instanceof Coalesce) {
			$this->walk($node->left, $escape, $conditional);
			$this->walk($node->right, $escape, true);

			return;
		}

		if (
			$node instanceof BooleanAnd
			|| $node instanceof BooleanOr
			|| $node instanceof LogicalAnd
			|| $node instanceof LogicalOr
		) {
			$this->walk($node->left, false, $conditional);
			$this->walk($node->right, false, true);

			return;
		}

		if ($node instanceof Match_) {
			$this->walk($node->cond, false, $conditional);
			foreach ($node->arms as $arm) {
				foreach ($arm->conds ?? [] as $cond) {
					$this->walk($cond, false, true);
				}

				$this->walk($arm->body, $escape, true);
			}

			return;
		}

		if (
			$node instanceof Concat
			|| $node instanceof Expr\ShellExec
			|| $node instanceof Node\Scalar\InterpolatedString
		) {
			foreach (self::children($node) as $sub) {
				if ($sub instanceof Expr) {
					$this->walk($sub, true, $conditional);
				}
			}

			return;
		}

		if ($node instanceof BinaryOp) {
			$this->walk($node->left, false, $conditional);
			$this->walk($node->right, false, $conditional);

			return;
		}

		if (
			$node instanceof Expr\BooleanNot
			|| $node instanceof Expr\Instanceof_
			|| $node instanceof Expr\Isset_
			|| $node instanceof Expr\Empty_
			|| $node instanceof Expr\Clone_
			|| $node instanceof Expr\ErrorSuppress
			|| (
				$node instanceof Cast
				&& !$node instanceof Cast\String_
				&& !$node instanceof Cast\Array_
				&& !$node instanceof Cast\Object_
			)
		) {
			foreach (self::children($node) as $sub) {
				if ($sub instanceof Expr) {
					$this->walk($sub, false, $conditional);
				}
			}

			return;
		}

		if ($node instanceof Cast\Object_) {
			$this->walk($node->expr, $escape, $conditional);

			return;
		}

		if ($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch) {
			$this->walk($node->var, false, $conditional);
			$this->name($node->name, $conditional);
			$this->magicFetches[] = [$node->var, $node];
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof StaticPropertyFetch) {
			if ($node->class instanceof Expr) {
				$this->walk($node->class, true, $conditional);
			}

			$this->name($node->name, $conditional);
			$this->value($node, $escape);

			return;
		}

		if ($node instanceof ArrayDimFetch) {
			$this->walk($node->var, false, $conditional);
			if ($node->dim !== null) {
				$this->walk($node->dim, true, $conditional);
			}

			$this->value($node, $escape);

			return;
		}

		if ($node instanceof Expr\Array_ || $node instanceof List_) {
			foreach ($node->items as $item) {
				if ($item === null) {
					continue;
				}

				if ($item->byRef) {
					$this->poison($item->value);
				}

				if ($item->key !== null) {
					$this->walk($item->key, true, $conditional);
				}

				$this->walk($item->value, true, $conditional);
			}

			return;
		}

		if ($node instanceof Expr\Exit_ || $node instanceof Expr\Throw_ || $node instanceof Expr\Print_) {
			$this->calls = $this->calls || !$node instanceof Expr\Throw_;
			foreach (self::children($node) as $sub) {
				if ($sub instanceof Expr) {
					$this->walk($sub, true, $conditional);
				}
			}

			return;
		}

		if ($node instanceof Expr\Yield_ || $node instanceof Expr\YieldFrom) {
			$this->calls = true;
			foreach (self::children($node) as $sub) {
				if ($sub instanceof Expr) {
					$this->walk($sub, true, $conditional);
				}
			}

			return;
		}

		if ($node instanceof Node\Scalar || $node instanceof Expr\ConstFetch || $node instanceof Expr\ClassConstFetch) {
			if ($node instanceof Expr\ClassConstFetch && $node->class instanceof Expr) {
				$this->walk($node->class, false, $conditional);
			}

			return;
		}

		foreach (self::children($node) as $sub) {
			if ($sub instanceof Node) {
				$this->walk($sub, true, $conditional);
			}
		}

		if ($escape && $node instanceof Expr) {
			$this->escaping[] = $node;
		}
	}

	/**
	 * @param Assign|AssignRef|AssignOp $node
	 */
	private function assignment(Expr $node, bool $escape, bool $conditional): void
	{
		if ($conditional) {
			$this->conditional[spl_object_id($node)] = true;
		}

		$target = $node->var;
		if ($node instanceof AssignRef) {
			$this->poison($target);
			$this->poison($node->expr);
			$this->target($target, $conditional);
			$this->walk($node->expr, true, $conditional);

			return;
		}

		if ($node instanceof AssignOp && !$node instanceof AssignOp\Coalesce) {
			$this->target($target, $conditional);
			$this->walk($node->expr, true, $conditional);

			return;
		}

		$value = $node->expr;
		$valueConditional = $conditional || $node instanceof AssignOp\Coalesce;
		if ($target instanceof Variable) {
			if (!is_string($target->name)) {
				$this->allLocals = true;
				$this->walk($target->name, true, $conditional);
				$this->walk($value, true, $valueConditional);

				return;
			}

			$this->walk($value, $escape, $valueConditional);

			return;
		}

		if ($target instanceof PropertyFetch) {
			$this->walk($target->var, false, $conditional);
			$this->name($target->name, $conditional);
			$this->magicFetches[] = [$target->var, $target];
			$this->stores[] = [self::PROPERTY_STORE, $target, $value];
			$this->walk($value, $escape, $valueConditional);

			return;
		}

		if ($target instanceof ArrayDimFetch) {
			$this->target($target, $conditional);
			$this->stores[] = [self::DIMENSION_STORE, $target, $value];
			$this->walk($value, $escape, $valueConditional);

			return;
		}

		$this->target($target, $conditional);
		$this->walk($value, true, $valueConditional);
	}

	// The parts of an assignment target that are evaluated: an object whose property is written, a dimension key.
	private function target(Expr $target, bool $conditional): void
	{
		if ($target instanceof Variable) {
			if (!is_string($target->name)) {
				$this->allLocals = true;
			}

			return;
		}

		if ($target instanceof ArrayDimFetch) {
			$this->target($target->var, $conditional);
			if ($target->dim !== null) {
				$this->walk($target->dim, true, $conditional);
			}

			return;
		}

		if ($target instanceof PropertyFetch || $target instanceof NullsafePropertyFetch) {
			$this->walk($target->var, false, $conditional);
			$this->name($target->name, $conditional);

			return;
		}

		if ($target instanceof List_ || $target instanceof Expr\Array_) {
			foreach ($target->items as $item) {
				if ($item === null) {
					continue;
				}

				if ($item->byRef) {
					$this->poison($item->value);
				}

				if ($item->key !== null) {
					$this->walk($item->key, true, $conditional);
				}

				$this->target($item->value, $conditional);
			}

			return;
		}

		$this->walk($target, true, $conditional);
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private function capture($closure, ?CallLike $call): void
	{
		$captured = [];
		if ($closure instanceof Closure) {
			foreach ($closure->uses as $use) {
				$captured[] = $use->var;
				if ($use->byRef) {
					$this->poison($use->var);
				}
			}
		} else {
			$parameters = [];
			foreach ($closure->params as $param) {
				if ($param->var instanceof Variable && is_string($param->var->name)) {
					$parameters[$param->var->name] = true;
				}
			}

			foreach ((new NodeFinder())->findInstanceOf([$closure->expr], Variable::class) as $variable) {
				if (is_string($variable->name) && !isset($parameters[$variable->name]) && $variable->name !== 'this') {
					$captured[] = $variable;
				}
			}
		}

		if (!$closure->static && self::mentionsThis($closure)) {
			$captured[] = new Variable('this', $closure->getAttributes());
		}

		if ($captured !== []) {
			$this->captures[] = [$closure, $captured, $call];
		}
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private static function mentionsThis($closure): bool
	{
		$body = $closure instanceof Closure ? $closure->stmts : [$closure->expr];

		return (new NodeFinder())->findFirst(
			$body,
			static fn (Node $node): bool => $node instanceof Variable && $node->name === 'this',
		) !== null;
	}

	private function arguments(CallLike $call, bool $conditional): void
	{
		if ($call->isFirstClassCallable()) {
			return;
		}

		foreach ($call->getArgs() as $arg) {
			if ($arg->byRef) {
				$this->poison($arg->value);
			}

			$this->walk($arg->value, false, $conditional, $call);
		}
	}

	/**
	 * @param Identifier|Expr|Name $name
	 */
	private function name(Node $name, bool $conditional): void
	{
		if ($name instanceof Expr) {
			$this->walk($name, true, $conditional);
		}
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function noteCall(Expr $call): void
	{
		if (
			!$call->name instanceof Identifier
			|| $call instanceof StaticCall
			|| !isset(ParentAccessors::methodNames()[$call->name->toString()])
		) {
			$this->calls = true;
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
			$sub = $node->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$children[] = $child;
				}
			}
		}

		return $children;
	}

	private function value(Expr $expr, bool $escape): void
	{
		if ($escape) {
			$this->escaping[] = $expr;
		}
	}

	private function poison(Node $target): void
	{
		if ($target instanceof Variable) {
			if (is_string($target->name)) {
				$this->poisoned[$target->name] = true;
			} else {
				$this->allLocals = true;
			}
		}
	}

}
