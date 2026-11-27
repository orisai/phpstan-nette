<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Summary\ScopeAccess;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;

// The locals of a body holding an array literal whose items the trace keeps by key: a local only ever assigned an
// array literal with literal keys or a call's result at statement level, and otherwise only read by a literal key,
// destructured at statement level or returned. What such a local holds under each key is kept as a local of its own
// (`$x['k']` reads it), a destructuring of such a local, of an array literal or of a call returning one assigns its
// targets by key, and a returned array is handed to a call whose result is consumed so. Any other use of the local
// leaves it as every array is otherwise: no object, its items out of sight where it is stored.
final class ArrayLocals
{

	private const SEALED = 'orisai.trace.arrayLocals';

	private const CONSUMED = 'orisai.trace.arrayConsumed';

	private const PREFIX = "\0arr:";

	// What a marker local holds: the local holds an array whose items are kept, or may hold one whose items are not.
	public const KEPT = "\0kept";

	public const UNKEPT = "\0unkept";

	private function __construct()
	{
	}

	public static function marker(string $name): string
	{
		return self::PREFIX . $name;
	}

	public static function item(string $name, string $key): string
	{
		return self::PREFIX . $name . "\0" . $key;
	}

	public static function isOfResult(string $local): bool
	{
		return strncmp($local, self::PREFIX . "\0call:", strlen(self::PREFIX) + 6) === 0;
	}

	public static function isItemOf(string $local, string $name): bool
	{
		$prefix = self::PREFIX . $name . "\0";

		return strncmp($local, $prefix, strlen($prefix)) === 0;
	}

	public static function itemKey(string $local, string $name): string
	{
		return (string) substr($local, strlen(self::PREFIX . $name . "\0"));
	}

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	public static function isKept($node, string $name): bool
	{
		return isset(self::sealed($node)[$name]);
	}

	/**
	 * Whether the result of the call is consumed as a kept array (destructured, or assigned to a kept local).
	 *
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	public static function isConsumed($node, CallLike $call): bool
	{
		self::sealed($node);

		return $call->getAttribute(self::CONSUMED) === true;
	}

	// The key of an array literal's item or a read, as PHP casts it: a decimal integer string is that integer.
	public static function key(?Expr $key): ?string
	{
		if ($key instanceof Int_) {
			return (string) $key->value;
		}

		if (!$key instanceof String_) {
			return null;
		}

		return preg_match('~^(0|-?[1-9][0-9]*)$~', $key->value) === 1 ? (string) (int) $key->value : $key->value;
	}

	/**
	 * The items of an array literal by key, null when one is spread, by reference, under a key that is no literal or
	 * itself an array literal (whose items Values does not keep).
	 *
	 * @return array<string, Expr>|null
	 */
	public static function literal(Expr $array): ?array
	{
		if (!$array instanceof Expr\Array_) {
			return null;
		}

		$items = [];
		$next = 0;
		foreach ($array->items as $item) {
			// @phpstan-ignore identical.alwaysFalse (php-parser 4)
			if ($item === null || $item->unpack || $item->byRef || $item->value instanceof Expr\Array_) {
				return null;
			}

			if ($item->key === null) {
				$key = (string) $next;
			} else {
				$key = self::key($item->key);
				if ($key === null) {
					return null;
				}
			}

			if (preg_match('~^-?[0-9]+$~', $key) === 1 && (int) $key >= $next) {
				$next = (int) $key + 1;
			}

			$items[$key] = $item->value;
		}

		return $items;
	}

	/**
	 * The locals a destructuring assigns by key, null when one is no plain local, by reference or nested.
	 *
	 * @return array<string, string>|null
	 */
	public static function targets(Expr $target): ?array
	{
		if (!$target instanceof List_ && !$target instanceof Expr\Array_) {
			return null;
		}

		$targets = [];
		$next = 0;
		foreach ($target->items as $item) {
			if ($item === null) {
				$next++;

				continue;
			}

			if (
				$item->byRef
				|| $item->unpack
				|| !$item->value instanceof Variable
				|| !is_string($item->value->name)
				|| $item->value->name === 'this'
			) {
				return null;
			}

			if ($item->key === null) {
				$key = (string) $next++;
			} else {
				$key = self::key($item->key);
				if ($key === null) {
					return null;
				}
			}

			$targets[$key] = $item->value->name;
		}

		return $targets;
	}

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @return array<string, true>
	 */
	private static function sealed($node): array
	{
		$known = $node->getAttribute(self::SEALED);
		if (is_array($known)) {
			return $known;
		}

		$state = ['bad' => [], 'seen' => [], 'scope' => false, 'calls' => []];
		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$state['bad'][$param->var->name] = true;
			}
		}

		if ($node instanceof Closure) {
			foreach ($node->uses as $use) {
				if (is_string($use->var->name)) {
					$state['bad'][$use->var->name] = true;
				}
			}
		}

		$body = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		self::walk($body, [], false, $state);

		$sealed = [];
		if (!$state['scope']) {
			foreach ($state['seen'] as $name => $_) {
				if (!isset($state['bad'][$name])) {
					$sealed[$name] = true;
				}
			}
		}

		foreach ($state['calls'] as [$call, $name]) {
			$call->setAttribute(self::CONSUMED, $name === null || isset($sealed[$name]));
		}

		$node->setAttribute(self::SEALED, $sealed);

		return $sealed;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param list<Node> $ancestors
	 * @param array{bad: array<string, true>, seen: array<string, true>, scope: bool, calls: list<array{CallLike, string|null}>} $state
	 */
	private static function walk(array $nodes, array $ancestors, bool $nested, array &$state): void
	{
		foreach ($nodes as $node) {
			if (!$node instanceof Node || $node instanceof Function_ || $node instanceof ClassLike) {
				continue;
			}

			if (
				($node instanceof Variable && !is_string($node->name))
				|| $node instanceof Expr\Include_
				|| $node instanceof Expr\Eval_
				|| ($node instanceof Expr\FuncCall && $node->name instanceof Name
					&& in_array(strtolower($node->name->toString()), ScopeAccess::FUNCTIONS, true))
			) {
				$state['scope'] = true;
			}

			if ($node instanceof Variable && is_string($node->name) && $node->name !== 'this') {
				if ($nested || !self::allowed($node, $ancestors)) {
					$state['bad'][$node->name] = true;
				} else {
					$state['seen'][$node->name] = true;
				}
			}

			$parent = $ancestors[count($ancestors) - 1] ?? null;
			if (
				!$nested
				&& $node instanceof Assign
				&& $parent instanceof Expression
				&& $node->expr instanceof CallLike
				&& !$node->expr instanceof New_
			) {
				if (self::targets($node->var) !== null) {
					$state['calls'][] = [$node->expr, null];
				} elseif ($node->var instanceof Variable && is_string($node->var->name)) {
					$state['calls'][] = [$node->expr, $node->var->name];
				}
			}

			$inner = $nested || $node instanceof Closure || $node instanceof ArrowFunction;
			$below = [...$ancestors, $node];
			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				if ($sub instanceof Node) {
					self::walk([$sub], $below, $inner, $state);
				} elseif (is_array($sub)) {
					self::walk($sub, $below, $inner, $state);
				}
			}
		}
	}

	/**
	 * @param list<Node> $ancestors
	 */
	private static function allowed(Variable $variable, array $ancestors): bool
	{
		$at = count($ancestors) - 1;
		$parent = $ancestors[$at] ?? null;
		$statement = ($ancestors[$at - 1] ?? null) instanceof Expression;
		if ($parent instanceof Assign) {
			if ($parent->var === $variable) {
				return $statement && (self::literal($parent->expr) !== null
					|| ($parent->expr instanceof CallLike && !$parent->expr instanceof New_));
			}

			return $statement && self::targets($parent->var) !== null;
		}

		if ($parent instanceof Return_) {
			return true;
		}

		if (!$parent instanceof ArrayDimFetch || $parent->var !== $variable || self::key($parent->dim) === null) {
			return false;
		}

		$top = $parent;
		while ($at > 0 && $ancestors[$at - 1] instanceof ArrayDimFetch && $ancestors[$at - 1]->var === $top) {
			$top = $ancestors[--$at];
		}

		$outer = $ancestors[$at - 1] ?? null;
		if (
			$outer instanceof Expr\AssignRef
			|| $outer instanceof Arg
			|| $outer instanceof Expr\PreInc
			|| $outer instanceof Expr\PreDec
			|| $outer instanceof Expr\PostInc
			|| $outer instanceof Expr\PostDec
			|| $outer instanceof Node\Stmt\Unset_
			|| $outer instanceof Node\Stmt\Foreach_
		) {
			return false;
		}

		if (($outer instanceof Assign || $outer instanceof Expr\AssignOp) && $outer->var === $top) {
			return false;
		}

		if ($outer instanceof Node\ArrayItem || $outer instanceof Expr\ArrayItem) {
			return !$outer->byRef && !($ancestors[$at - 2] ?? null) instanceof List_;
		}

		return true;
	}

}
