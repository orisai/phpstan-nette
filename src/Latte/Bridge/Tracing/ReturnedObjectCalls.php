<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use SplObjectStorage;
use function array_search;
use function assert;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function strtolower;

/**
 * The calls a body makes on the object a call returns, by the methods named: the object discarded, called on in its
 * statement or held in a local only called on, each call's result discarded.
 */
final class ReturnedObjectCalls
{

	private const SCOPE_FUNCTIONS = ['compact', 'extract', 'get_defined_vars'];

	/**
	 * @param MethodCall|StaticCall $call
	 * @param Stmt|null $stmt the statement holding the call, null for one the object may leave
	 * @param ClassMethod|Function_|Closure|ArrowFunction $body
	 * @param array<string, int> $methods lower-cased method names, each with the position of its argument read
	 * @return list<array{Expr, bool}>|null the read arguments, each with whether the call may not happen; null where the
	 *         object may be called elsewhere
	 */
	public function of(Expr $call, ?Stmt $stmt, Node $body, array $methods): ?array
	{
		if ($methods === [] || $stmt === null) {
			return $methods === [] ? [] : null;
		}

		/** @var SplObjectStorage<Node, Node> $parents */
		$parents = new SplObjectStorage();
		self::connect($body, $parents);
		$holder = $call;
		$arguments = [];
		if (self::isCalledBy($call, $parents, $methods)) {
			$holder = $parents[$call];
			assert($holder instanceof MethodCall);
			$argument = self::argument($holder, $methods);
			if ($argument !== null) {
				$arguments[] = [$argument, false];
			}

			if (self::isCalledBy($holder, $parents, $methods)) {
				return null;
			}
		}

		$parent = $parents->contains($holder) ? $parents[$holder] : null;
		if ($parent === $stmt && $stmt instanceof Expression) {
			return $arguments;
		}

		if (
			$holder !== $call
			|| !$parent instanceof Assign
			|| !$parent->var instanceof Variable
			|| !is_string($parent->var->name)
			|| $parents[$parent] !== $stmt
			|| $body instanceof ArrowFunction
		) {
			return null;
		}

		$local = $parent->var;
		$name = $local->name;
		$stmts = $parents->contains($stmt) ? self::statementsOf($parents[$stmt], $stmt) : [];
		foreach ((new NodeFinder())->find($body, static fn (Node $node): bool => $node instanceof Variable
			|| ($node instanceof FuncCall && $node->name instanceof Name
				&& in_array(strtolower($node->name->toString()), self::SCOPE_FUNCTIONS, true))) as $node) {
			if (!$node instanceof Variable || !is_string($node->name)) {
				return null;
			}

			if ($node === $local || $node->name !== $name) {
				continue;
			}

			$outer = $parents[$node];
			$statement = $outer instanceof MethodCall && $outer->var === $node ? $parents[$outer] : null;
			if (!$outer instanceof MethodCall || !$statement instanceof Expression) {
				return null;
			}

			$argument = self::argument($outer, $methods);
			if ($argument !== null) {
				$arguments[] = [$argument, !self::runsAfter($statement, $stmt, $stmts)];
			}
		}

		return $arguments;
	}

	/**
	 * @param SplObjectStorage<Node, Node> $parents
	 * @param array<string, int> $methods
	 */
	private static function isCalledBy(Expr $holder, SplObjectStorage $parents, array $methods): bool
	{
		$outer = $parents->contains($holder) ? $parents[$holder] : null;

		return $outer instanceof MethodCall
			&& $outer->var === $holder
			&& $outer->name instanceof Identifier
			&& isset($methods[$outer->name->toLowerString()]);
	}

	/**
	 * @param array<string, int> $methods
	 */
	private static function argument(MethodCall $call, array $methods): ?Expr
	{
		if (
			!$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
			|| !isset($methods[$call->name->toLowerString()])
		) {
			return null;
		}

		$argument = $call->getArgs()[$methods[$call->name->toLowerString()]] ?? null;

		return $argument === null ? null : $argument->value;
	}

	/**
	 * Whether the statement is one of the list holding the defining one, after it, with nothing between leaving it.
	 *
	 * @param list<Stmt> $stmts
	 */
	private static function runsAfter(Expression $statement, Stmt $stmt, array $stmts): bool
	{
		$from = array_search($stmt, $stmts, true);
		$to = array_search($statement, $stmts, true);
		if (!is_int($from) || !is_int($to) || $to < $from) {
			return false;
		}

		for ($i = $from + 1; $i < $to; $i++) {
			if ((new NodeFinder())->findFirst($stmts[$i], static fn (Node $node): bool => $node instanceof Return_
				|| $node instanceof Throw_
				|| $node instanceof Exit_
				|| $node instanceof Goto_
				|| $node instanceof Break_
				|| $node instanceof Continue_) !== null) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return list<Stmt>
	 */
	private static function statementsOf(Node $parent, Stmt $stmt): array
	{
		foreach ($parent->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $parent->$name;
			if (is_array($sub) && in_array($stmt, $sub, true)) {
				$stmts = [];
				foreach ($sub as $node) {
					if ($node instanceof Stmt) {
						$stmts[] = $node;
					}
				}

				return $stmts;
			}
		}

		return []; // @codeCoverageIgnore a statement's parent holds it in a list of its sub-nodes
	}

	/**
	 * @param SplObjectStorage<Node, Node> $parents
	 */
	private static function connect(Node $node, SplObjectStorage $parents): void
	{
		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$parents[$child] = $node;
					self::connect($child, $parents);
				}
			}
		}
	}

}
