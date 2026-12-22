<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use SplObjectStorage;
use function in_array;
use function strtolower;

/**
 * A presenter's read of the `action` parameter of its request, and the conditions on it the Nette tracing decides per
 * path: a comparison with a string, or `in_array()` with an array of strings, in an `if` or `elseif` condition.
 */
final class ActionParameter
{

	private function __construct()
	{
	}

	/**
	 * Whether a key names the action parameter: `'action'`, `ActionKey` or `ACTION_KEY`.
	 */
	public static function isKey(?Node $key): bool
	{
		return ($key instanceof String_ && $key->value === 'action')
			|| (
				$key instanceof ClassConstFetch
				&& $key->name instanceof Identifier
				&& in_array($key->name->toString(), ['ActionKey', 'ACTION_KEY'], true)
			);
	}

	/**
	 * Whether an expression reads the action parameter of the presenter's own request: `getParameter()`, an offset of
	 * `getParameters()` or of `$this->params`, of `$this` or of `$this->getRequest()`.
	 */
	public static function isRead(Expr $expression): bool
	{
		if ($expression instanceof MethodCall && self::named($expression, 'getparameter')) {
			$key = $expression->getArgs()[0]->value ?? null;

			return self::isOwnRequest($expression->var) && self::isKey($key);
		}

		if (!$expression instanceof ArrayDimFetch || !self::isKey($expression->dim)) {
			return false;
		}

		$parameters = $expression->var;
		if ($parameters instanceof PropertyFetch) {
			return self::isThis($parameters->var)
				&& $parameters->name instanceof Identifier
				&& $parameters->name->toString() === 'params';
		}

		return $parameters instanceof MethodCall
			&& self::named($parameters, 'getparameters')
			&& self::isOwnRequest($parameters->var);
	}

	/**
	 * The reads of the action parameter in the conditions the Nette tracing decides.
	 *
	 * @param array<Node> $statements
	 * @return SplObjectStorage<Expr, null>
	 */
	public static function decidedReads(array $statements): SplObjectStorage
	{
		/** @var SplObjectStorage<Expr, null> $reads */
		$reads = new SplObjectStorage();
		$finder = new NodeFinder();
		foreach ($finder->find(
			$statements,
			static fn (Node $node): bool => $node instanceof If_ || $node instanceof ElseIf_,
		) as $branch) {
			if ($branch instanceof If_ || $branch instanceof ElseIf_) {
				self::collect($branch->cond, $reads);
			}
		}

		return $reads;
	}

	/**
	 * @param SplObjectStorage<Expr, null> $reads
	 */
	private static function collect(Expr $condition, SplObjectStorage $reads): void
	{
		if ($condition instanceof BooleanNot) {
			self::collect($condition->expr, $reads);

			return;
		}

		if (
			$condition instanceof BooleanAnd
			|| $condition instanceof BooleanOr
			|| $condition instanceof LogicalAnd
			|| $condition instanceof LogicalOr
		) {
			self::collect($condition->left, $reads);
			self::collect($condition->right, $reads);

			return;
		}

		if (
			$condition instanceof Identical
			|| $condition instanceof Equal
			|| $condition instanceof NotIdentical
			|| $condition instanceof NotEqual
		) {
			foreach ([[$condition->left, $condition->right], [$condition->right, $condition->left]] as [$read, $other]) {
				if ($other instanceof String_ && self::isRead($read)) {
					$reads->attach($read);
				}
			}

			return;
		}

		if (
			$condition instanceof FuncCall
			&& $condition->name instanceof Name
			&& strtolower($condition->name->toString()) === 'in_array'
		) {
			$needle = $condition->args[0] ?? null;
			$haystack = $condition->args[1] ?? null;
			if (
				$needle instanceof Arg
				&& $haystack instanceof Arg
				&& $haystack->value instanceof Array_
				&& self::isRead($needle->value)
				&& self::strings($haystack->value)
			) {
				$reads->attach($needle->value);
			}
		}
	}

	private static function strings(Array_ $array): bool
	{
		foreach ($array->items as $item) {
			if (!$item->value instanceof String_ || $item->key !== null || $item->unpack) {
				return false;
			}
		}

		return true;
	}

	private static function isOwnRequest(Expr $receiver): bool
	{
		return self::isThis($receiver)
			|| (
				$receiver instanceof MethodCall
				&& self::named($receiver, 'getrequest')
				&& $receiver->getArgs() === []
				&& self::isThis($receiver->var)
			);
	}

	private static function isThis(Expr $expression): bool
	{
		return $expression instanceof Variable && $expression->name === 'this';
	}

	private static function named(MethodCall $call, string $name): bool
	{
		return $call->name instanceof Identifier && $call->name->toLowerString() === $name;
	}

}
