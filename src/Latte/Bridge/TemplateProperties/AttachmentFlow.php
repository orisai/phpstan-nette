<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use function array_keys;
use function in_array;
use function is_array;
use function is_string;
use function spl_object_id;
use function strncmp;

// What a local variable holds where a render*() of it is called (TemplatePropertyJudge::attachment()), by a forward
// pass over one body: attached (an addComponent() of it on every path before, not assigned since), fresh (a `new` of a
// class assigned on every path before, neither attached nor handed anywhere since) or open. A variable bound by
// reference or passed to a call other than addComponent() is open in the whole body, and so is every variable of a body
// with a dynamic variable, extract(), eval or goto; a loop, a switch or a try opens the variables it mentions, a branch
// keeps what all its ways agree on. An attach whose variable a fresh object replaced before a render reading the fresh
// object is superseded: the render is judged as if it had never been written.
/**
 * @phpstan-type Fact array{0: 'attached', 1: array<int, true>}|array{0: 'fresh', 1: string, 2: array<int, true>}
 */
final class AttachmentFlow
{

	public const ATTACHED = 'attached';

	public const FRESH = 'fresh';

	public const OPEN = 'open';

	private const OPAQUE_FUNCTIONS = ['compact', 'extract', 'get_defined_vars', 'parse_str'];

	private bool $opaque = false;

	/** @var array<string, true> */
	private array $pinned = [];

	/** @var array<int, array{self::ATTACHED|self::FRESH|self::OPEN, string|null}> */
	private array $renders = [];

	/** @var array<int, true> */
	private array $replaced = [];

	/** @var array<int, true> */
	private array $used = [];

	/**
	 * @param array<Node> $stmts
	 */
	public static function of(array $stmts): self
	{
		$flow = new self();
		$flow->prepass($stmts);
		if (!$flow->opaque) {
			$flow->stmts($stmts, []);
		}

		return $flow;
	}

	/**
	 * @return array<int, array{self::ATTACHED|self::FRESH|self::OPEN, string|null}>
	 */
	public function renders(): array
	{
		return $this->renders;
	}

	/**
	 * @return array<int, true>
	 */
	public function superseded(): array
	{
		$superseded = [];
		foreach (array_keys($this->replaced) as $attach) {
			if (!isset($this->used[$attach])) {
				$superseded[$attach] = true;
			}
		}

		return $superseded;
	}

	/**
	 * @param array<Node> $nodes
	 */
	private function prepass(array $nodes): void
	{
		foreach ($nodes as $node) {
			if ($node instanceof Stmt\ClassLike || $node instanceof Stmt\Function_) {
				continue;
			}

			if (
				$node instanceof Stmt\Goto_
				|| $node instanceof Stmt\Label
				|| $node instanceof Expr\Eval_
				|| $node instanceof Expr\Include_
				|| $node instanceof Expr\Variable && (!is_string($node->name) || $node->name === 'GLOBALS')
				|| $node instanceof Expr\FuncCall
					&& $node->name instanceof Name
					&& in_array($node->name->toLowerString(), self::OPAQUE_FUNCTIONS, true)
			) {
				$this->opaque = true;

				return;
			}

			if ($node instanceof Expr\AssignRef) {
				$this->pin($node->var);
				$this->pin($node->expr);
			} elseif (($node instanceof Expr\ClosureUse || $node instanceof Node\Param) && $node->byRef) {
				$this->pin($node->var);
			} elseif ($node instanceof Node\ArrayItem && $node->byRef) {
				$this->pin($node->value);
			} elseif ($node instanceof Stmt\Foreach_ && $node->byRef) {
				$this->pin($node->valueVar);
			} elseif ($node instanceof Stmt\Global_) {
				foreach ($node->vars as $var) {
					$this->pin($var);
				}
			} elseif ($node instanceof Node\StaticVar) {
				$this->pin($node->var);
			} elseif ($node instanceof Expr\CallLike && !$node->isFirstClassCallable()) {
				foreach ($node->getArgs() as $i => $arg) {
					if ($i !== 0 || !self::isAttach($node)) {
						$this->pin($arg->value);
					}
				}
			}

			$this->prepass(self::children($node));
		}
	}

	private function pin(?Node $node): void
	{
		if ($node instanceof Expr\Variable && is_string($node->name)) {
			$this->pinned[$node->name] = true;
		}
	}

	/**
	 * @param array<Node> $stmts
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>|null
	 */
	private function stmts(array $stmts, array $state): ?array
	{
		foreach ($stmts as $stmt) {
			if ($state === null) {
				return null;
			}

			$state = $this->stmt($stmt, $state);
		}

		return $state;
	}

	/**
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>|null
	 */
	private function stmt(Node $stmt, array $state): ?array
	{
		if ($stmt instanceof Stmt\ClassLike || $stmt instanceof Stmt\Function_) {
			return $state;
		}

		if ($stmt instanceof Stmt\Expression) {
			$state = $this->expr($stmt->expr, $state);

			return $stmt->expr instanceof Expr\Throw_ || $stmt->expr instanceof Expr\Exit_ ? null : $state;
		}

		if ($stmt instanceof Stmt\Return_) {
			if ($stmt->expr !== null) {
				$this->expr($stmt->expr, $state);
			}

			return null;
		}

		if ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
			return null;
		}

		if ($stmt instanceof Stmt\Block) {
			return $this->stmts($stmt->stmts, $state);
		}

		if ($stmt instanceof Stmt\Unset_) {
			foreach ($stmt->vars as $var) {
				if ($var instanceof Expr\Variable && is_string($var->name)) {
					unset($state[$var->name]);
				} else {
					$state = $this->expr($var, $state);
				}
			}

			return $state;
		}

		if ($stmt instanceof Stmt\If_) {
			$state = $this->expr($stmt->cond, $state);
			$ways = [$this->stmts($stmt->stmts, $state)];
			foreach ($stmt->elseifs as $elseif) {
				$state = $this->expr($elseif->cond, $state);
				$ways[] = $this->stmts($elseif->stmts, $state);
			}

			$ways[] = $stmt->else === null ? $state : $this->stmts($stmt->else->stmts, $state);

			return self::join($ways);
		}

		if (
			$stmt instanceof Stmt\For_
			|| $stmt instanceof Stmt\Foreach_
			|| $stmt instanceof Stmt\While_
			|| $stmt instanceof Stmt\Do_
			|| $stmt instanceof Stmt\Switch_
			|| $stmt instanceof Stmt\TryCatch
			|| $stmt instanceof Stmt\Declare_
		) {
			return $this->region($stmt, $state);
		}

		$children = self::children($stmt);
		foreach ($children as $child) {
			if ($child instanceof Stmt) {
				return $this->region($stmt, $state);
			}
		}

		foreach ($children as $child) {
			if ($child instanceof Expr) {
				$state = $this->expr($child, $state);
			}
		}

		return $state;
	}

	// A statement whose parts may run any number of times or stop part way: each part from the state before with the
	// variables the statement mentions open, and those open after it.

	/**
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>
	 */
	private function region(Node $node, array $state): array
	{
		foreach (array_keys(self::mentioned([$node])) as $name) {
			unset($state[$name]);
		}

		$this->parts($node, $state);

		return $state;
	}

	/**
	 * @param array<string, Fact> $state
	 */
	private function parts(Node $node, array $state): void
	{
		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			if ($name === 'stmts' && is_array($sub)) {
				$this->stmts($sub, $state);

				continue;
			}

			foreach (is_array($sub) ? $sub : [$sub] as $item) {
				if ($item instanceof Expr) {
					$this->expr($item, $state);
				} elseif ($item instanceof Stmt) {
					$this->stmt($item, $state);
				} elseif ($item instanceof Node) {
					$this->parts($item, $state);
				}
			}
		}
	}

	/**
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>
	 */
	private function expr(Expr $expr, array $state): array
	{
		if ($expr instanceof Expr\Variable) {
			if (is_string($expr->name)) {
				unset($state[$expr->name]);
			}

			return $state;
		}

		if ($expr instanceof Expr\Closure || $expr instanceof Expr\ArrowFunction) {
			return $this->closure($expr, $state);
		}

		if ($expr instanceof Expr\Assign && self::variableName($expr->var) !== null) {
			$name = self::variableName($expr->var);
			$state = $this->expr($expr->expr, $state);
			$before = $state[$name] ?? null;
			unset($state[$name]);
			if (
				!isset($this->pinned[$name])
				&& $expr->expr instanceof Expr\New_
				&& $expr->expr->class instanceof Name
			) {
				$replaced = [];
				if ($before !== null) {
					$replaced = $before[0] === self::ATTACHED ? $before[1] : $before[2];
				}

				$state[$name] = [self::FRESH, $expr->expr->class->toLowerString(), $replaced];
			}

			return $state;
		}

		if ($expr instanceof Expr\Assign || $expr instanceof Expr\AssignRef || $expr instanceof Expr\AssignOp) {
			$state = $this->target($expr->var, $state);
			if ($expr instanceof Expr\AssignOp\Coalesce) {
				return self::join([$state, $this->expr($expr->expr, $state)]) ?? $state;
			}

			return $this->expr($expr->expr, $state);
		}

		if ($expr instanceof Expr\MethodCall || $expr instanceof Expr\NullsafeMethodCall) {
			return $this->methodCall($expr, $state);
		}

		if (
			$expr instanceof Expr\PropertyFetch
			|| $expr instanceof Expr\NullsafePropertyFetch
			|| $expr instanceof Expr\ArrayDimFetch
		) {
			if (!$expr->var instanceof Expr\Variable) {
				$state = $this->expr($expr->var, $state);
			}

			$part = $expr instanceof Expr\ArrayDimFetch ? $expr->dim : $expr->name;

			return $part instanceof Expr ? $this->expr($part, $state) : $state;
		}

		if (
			$expr instanceof Expr\Isset_
			|| $expr instanceof Expr\Empty_
			|| $expr instanceof Expr\Instanceof_
			|| $expr instanceof Expr\BinaryOp\Identical
			|| $expr instanceof Expr\BinaryOp\NotIdentical
			|| $expr instanceof Expr\BinaryOp\Equal
			|| $expr instanceof Expr\BinaryOp\NotEqual
		) {
			foreach (self::children($expr) as $child) {
				if ($child instanceof Expr && !$child instanceof Expr\Variable) {
					$state = $this->expr($child, $state);
				}
			}

			return $state;
		}

		if ($expr instanceof Expr\Ternary) {
			$state = $this->expr($expr->cond, $state);

			return self::join([
				$expr->if === null ? $state : $this->expr($expr->if, $state),
				$this->expr($expr->else, $state),
			]) ?? $state;
		}

		if (
			$expr instanceof Expr\BinaryOp\BooleanAnd
			|| $expr instanceof Expr\BinaryOp\BooleanOr
			|| $expr instanceof Expr\BinaryOp\LogicalAnd
			|| $expr instanceof Expr\BinaryOp\LogicalOr
			|| $expr instanceof Expr\BinaryOp\Coalesce
		) {
			$state = $this->expr($expr->left, $state);

			return self::join([$state, $this->expr($expr->right, $state)]) ?? $state;
		}

		if ($expr instanceof Expr\Match_) {
			return $this->region($expr, $state);
		}

		foreach (self::children($expr) as $child) {
			if ($child instanceof Expr) {
				$state = $this->expr($child, $state);
			} elseif ($child instanceof Node\Arg || $child instanceof Node\ArrayItem) {
				$state = $this->expr($child->value, $state);
				if ($child instanceof Node\ArrayItem && $child->key !== null) {
					$state = $this->expr($child->key, $state);
				}
			}
		}

		return $state;
	}

	/**
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>
	 */
	private function target(Expr $target, array $state): array
	{
		if ($target instanceof Expr\Variable) {
			return $this->expr($target, $state);
		}

		if ($target instanceof Expr\List_ || $target instanceof Expr\Array_) {
			foreach ($target->items as $item) {
				if ($item !== null) {
					$state = $this->target($item->value, $state);
				}
			}

			return $state;
		}

		return $this->expr($target, $state);
	}

	/**
	 * @param Expr\MethodCall|Expr\NullsafeMethodCall $call
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>
	 */
	private function methodCall(Expr $call, array $state): array
	{
		$method = $call->name instanceof Identifier ? $call->name->toLowerString() : null;
		$receiver = self::variableName($call->var);
		if ($receiver === null && !($call->var instanceof Expr\Variable && $call->var->name === 'this')) {
			$state = $this->expr($call->var, $state);
		}

		if ($call->name instanceof Expr) {
			$state = $this->expr($call->name, $state);
		}

		$attached = null;
		foreach ($call->isFirstClassCallable() ? [] : $call->getArgs() as $i => $arg) {
			$value = $arg->value;
			if ($i === 0 && self::isAttach($call)) {
				$name = self::variableName($value);
				if ($name !== null) {
					$attached = [$name, $value];

					continue;
				}

				if ($value instanceof Expr\Assign && self::variableName($value->var) !== null) {
					$attached = [self::variableName($value->var), $value];
				}
			}

			$state = $this->expr($value, $state);
		}

		if ($attached !== null && !isset($this->pinned[$attached[0]])) {
			$state[$attached[0]] = [self::ATTACHED, [spl_object_id($attached[1]) => true]];
		}

		if ($receiver === null) {
			return $state;
		}

		if ($method !== null && strncmp($method, 'render', 6) === 0) {
			$this->rendered($call->var, $receiver, $state);
		} elseif ($method === null || $method === 'setparent') {
			unset($state[$receiver]);
		}

		return $state;
	}

	/**
	 * @param array<string, Fact> $state
	 */
	private function rendered(Expr $receiver, string $name, array $state): void
	{
		$fact = isset($this->pinned[$name]) ? null : $state[$name] ?? null;
		if ($fact === null) {
			$this->renders[spl_object_id($receiver)] = [self::OPEN, null];
		} elseif ($fact[0] === self::ATTACHED) {
			$this->renders[spl_object_id($receiver)] = [self::ATTACHED, null];
			$this->used += $fact[1];
		} else {
			$this->renders[spl_object_id($receiver)] = [self::FRESH, $fact[1]];
			$this->replaced += $fact[2];
		}
	}

	// A closure keeps what it captures by value attached; a fresh object it captures may be attached whenever it runs.

	/**
	 * @param Expr\Closure|Expr\ArrowFunction $closure
	 * @param array<string, Fact> $state
	 * @return array<string, Fact>
	 */
	private function closure(FunctionLike $closure, array $state): array
	{
		$captured = [];
		if ($closure instanceof Expr\Closure) {
			foreach ($closure->uses as $use) {
				if (is_string($use->var->name)) {
					$captured[$use->var->name] = true;
				}
			}
		} else {
			$captured = self::mentioned([$closure->expr]);
		}

		foreach ($closure->getParams() as $param) {
			if ($param->var instanceof Expr\Variable && is_string($param->var->name)) {
				unset($captured[$param->var->name]);
			}
		}

		$inner = [];
		foreach (array_keys($captured) as $name) {
			$fact = $state[$name] ?? null;
			if ($fact === null) {
				continue;
			}

			if ($fact[0] === self::ATTACHED) {
				$inner[$name] = $fact;
			} else {
				unset($state[$name]);
			}
		}

		if ($closure instanceof Expr\Closure) {
			$this->stmts($closure->stmts, $inner);
		} else {
			$this->expr($closure->expr, $inner);
		}

		return $state;
	}

	/**
	 * @param list<array<string, Fact>|null> $ways
	 * @return array<string, Fact>|null
	 */
	private static function join(array $ways): ?array
	{
		$joined = null;
		foreach ($ways as $way) {
			if ($way === null) {
				continue;
			}

			if ($joined === null) {
				$joined = $way;

				continue;
			}

			$next = [];
			foreach ($joined as $name => $fact) {
				$merged = isset($way[$name]) ? self::merged($fact, $way[$name]) : null;
				if ($merged !== null) {
					$next[$name] = $merged;
				}
			}

			$joined = $next;
		}

		return $joined;
	}

	/**
	 * @param Fact $fact
	 * @param Fact $other
	 * @return Fact|null
	 */
	private static function merged(array $fact, array $other): ?array
	{
		if ($fact[0] === self::ATTACHED) {
			return $other[0] === self::ATTACHED ? [self::ATTACHED, $fact[1] + $other[1]] : null;
		}

		return $other[0] === self::FRESH && $other[1] === $fact[1]
			? [self::FRESH, $fact[1], $fact[2] + $other[2]]
			: null;
	}

	/**
	 * @param Expr\CallLike $call
	 */
	private static function isAttach(Expr $call): bool
	{
		return ($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall)
			&& $call->name instanceof Identifier
			&& $call->name->toLowerString() === 'addcomponent';
	}

	private static function variableName(Expr $expr): ?string
	{
		return $expr instanceof Expr\Variable && is_string($expr->name) && $expr->name !== 'this' ? $expr->name : null;
	}

	/**
	 * @param array<Node> $nodes
	 * @return array<string, true>
	 */
	private static function mentioned(array $nodes): array
	{
		$names = [];
		foreach ($nodes as $node) {
			if ($node instanceof Stmt\ClassLike || $node instanceof Stmt\Function_) {
				continue;
			}

			if ($node instanceof Expr\Variable && is_string($node->name)) {
				$names[$node->name] = true;
			}

			$names += self::mentioned(self::children($node));
		}

		return $names;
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

}
