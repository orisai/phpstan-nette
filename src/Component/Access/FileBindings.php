<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use function count;
use function is_array;
use function is_string;

/**
 * What the variables of one file are assigned, per function, closure and the code outside of any.
 */
final class FileBindings
{

	/** A parameter of a function or a method. */
	public const PARAMETER = 1;

	/** A variable bound by something else than plain assignments. */
	public const UNKNOWN = 2;

	/** A variable the code never assigns. */
	public const UNASSIGNED = 3;

	/** A parameter of a closure. */
	public const CLOSURE_PARAMETER = 4;

	private const ELEMENT = 'oriNetteElement';

	private const KEY = 'oriNetteKey';

	/** @var list<array{int, int, bool, array<string, true>, int}> start, end, whether it is an arrow function, captured names, parent */
	private array $functions = [[0, 0, false, [], 0]];

	/** @var list<array<string, self::PARAMETER|self::CLOSURE_PARAMETER|self::UNKNOWN|list<Expr>>> */
	private array $variables = [[]];

	/** @var list<array<string, true>> */
	private array $used = [[]];

	/** @var list<array<string, true>> the variables whose array something else than an assignment may change */
	private array $changed = [[]];

	/**
	 * @param array<Node> $nodes
	 */
	public function __construct(array $nodes)
	{
		$this->collect($nodes, 0);
	}

	/**
	 * @return self::PARAMETER|self::CLOSURE_PARAMETER|self::UNKNOWN|self::UNASSIGNED|non-empty-list<Expr> the expressions assigned to it
	 */
	public function of(Variable $variable)
	{
		$name = $variable->name;
		$position = $variable->getStartFilePos();
		if (!is_string($name) || $position < 0) {
			return self::UNKNOWN;
		}

		$function = $this->holderOf($name, $this->functionAt($position));
		$bound = $this->variables[$function][$name] ?? null;
		if ($bound === null || $bound === []) {
			return $function === 0 ? self::UNASSIGNED : self::UNKNOWN;
		}

		return $bound;
	}

	/**
	 * The position the code starts at of the function, method or closure the variable is a parameter or a local of.
	 */
	public function functionOf(Variable $variable): int
	{
		$function = $this->functionAt($variable->getStartFilePos());
		if (is_string($variable->name)) {
			$function = $this->holderOf($variable->name, $function);
		}

		return $this->functions[$function][0];
	}

	/**
	 * Whether the expression stands for an element of a collection, `$collection[$variable]` for what a `foreach` gives
	 * the variable.
	 *
	 * @phpstan-assert-if-true =ArrayDimFetch $expr
	 */
	public static function isElement(Expr $expr): bool
	{
		return $expr instanceof ArrayDimFetch && $expr->getAttribute(self::ELEMENT) === true;
	}

	/**
	 * Whether the expression stands for a key of a collection, `$collection[$variable]` for what a `foreach` gives the
	 * variable of the key.
	 *
	 * @phpstan-assert-if-true =ArrayDimFetch $expr
	 */
	public static function isKey(Expr $expr): bool
	{
		return $expr instanceof ArrayDimFetch && $expr->getAttribute(self::KEY) === true;
	}

	/**
	 * Whether the array the variable holds may get other items than it is assigned with.
	 */
	public function mayChangeItems(Variable $variable): bool
	{
		$name = $variable->name;

		return !is_string($name)
			|| isset($this->changed[$this->holderOf($name, $this->functionAt($variable->getStartFilePos()))][$name]);
	}

	/**
	 * Whether anything is called on the variable, read of it or handed over by it.
	 */
	public function isUsed(Variable $variable): bool
	{
		$name = $variable->name;

		return is_string($name)
			&& isset($this->used[$this->holderOf($name, $this->functionAt($variable->getStartFilePos()))][$name]);
	}

	/**
	 * Whether the component a site reads goes into a variable whose uses are judged as uses of the component.
	 */
	public function isReadLater(ActionSite $site): bool
	{
		$read = $site->getRead();
		$variable = $read === null ? null : JudgedReadNodeVisitor::assignedTo($read);

		return $variable !== null && $this->isUsed($variable);
	}

	/**
	 * Whether the node stands in the function itself, not in one inside it.
	 */
	public function isOf(Node $node, FunctionLike $function): bool
	{
		return $this->functions[$this->functionAt($node->getStartFilePos())][0] === $function->getStartFilePos();
	}

	private function functionAt(int $position): int
	{
		$innermost = 0;
		for ($index = 1; $index < count($this->functions); $index++) {
			if ($this->functions[$index][0] > $position) {
				break;
			}

			if ($this->functions[$index][1] >= $position) {
				$innermost = $index;
			}
		}

		return $innermost;
	}

	private function holderOf(string $name, int $function): int
	{
		while (
			($this->functions[$function][2] && !isset($this->variables[$function][$name]))
			|| isset($this->functions[$function][3][$name])
		) {
			$function = $this->functions[$function][4];
		}

		return $function;
	}

	/**
	 * @param array<mixed> $nodes
	 */
	private function collect(array $nodes, int $function): void
	{
		foreach ($nodes as $node) {
			if (is_array($node)) {
				$this->collect($node, $function);
			} elseif ($node instanceof Node) {
				$inner = $function;
				if ($node instanceof FunctionLike) {
					$inner = $this->enter($node, $function);
				} else {
					$this->bind($node, $function);
				}

				foreach ($node->getSubNodeNames() as $subNode) {
					$value = $node->$subNode; // @phpstan-ignore property.dynamicName
					if ($value instanceof Node) {
						$this->collect([$value], $inner);
					} elseif (is_array($value)) {
						$this->collect($value, $inner);
					}
				}
			}
		}
	}

	private function enter(FunctionLike $node, int $parent): int
	{
		$captured = [];
		foreach ($node instanceof Closure ? $node->uses : [] as $use) {
			if (is_string($use->var->name)) {
				$captured[$use->var->name] = true;
			}
		}

		$variables = [];
		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$variables[$param->var->name] = $node instanceof Closure || $node instanceof ArrowFunction
					? self::CLOSURE_PARAMETER
					: self::PARAMETER;
			}
		}

		$this->functions[] = [
			$node->getStartFilePos(),
			$node->getEndFilePos(),
			$node instanceof ArrowFunction,
			$captured,
			$parent,
		];
		$this->variables[] = $variables;
		$this->used[] = [];
		$this->changed[] = [];

		return count($this->functions) - 1;
	}

	private function bind(Node $node, int $function): void
	{
		if ($node instanceof Assign) {
			if ($node->var instanceof Variable) {
				$this->assign($node->var, $node->expr, $function);
			} elseif ($node->var instanceof List_) {
				$this->unknown($node->var, $function);
			}
		} elseif ($node instanceof AssignOp\Coalesce) {
			if ($node->var instanceof Variable) {
				$this->assign($node->var, $node->expr, $function);
			}
		} elseif ($node instanceof AssignOp) {
			$this->unknown($node->var, $function);
		} elseif ($node instanceof AssignRef) {
			$this->unknown($node->var, $function);
			$this->unknown($node->expr, $function);
		} elseif ($node instanceof Foreach_) {
			if ($node->valueVar instanceof Variable && !$node->byRef) {
				$this->assign(
					$node->valueVar,
					new ArrayDimFetch($node->expr, $node->valueVar, [self::ELEMENT => true]),
					$function,
				);
			} else {
				$this->unknown($node->valueVar, $function);
			}

			if ($node->byRef) {
				$this->change($node->expr, $function);
			}

			if ($node->keyVar instanceof Variable) {
				$this->assign(
					$node->keyVar,
					new ArrayDimFetch($node->expr, $node->keyVar, [self::KEY => true]),
					$function,
				);
			}
		} elseif ($node instanceof Catch_) {
			if ($node->var !== null) {
				$this->unknown($node->var, $function);
			}
		} elseif ($node instanceof Global_) {
			foreach ($node->vars as $var) {
				$this->unknown($var, $function);
			}
		} elseif ($node instanceof Static_) {
			foreach ($node->vars as $var) {
				$this->unknown($var->var, $function);
			}
		} elseif (
			$node instanceof MethodCall
			|| $node instanceof NullsafeMethodCall
			|| $node instanceof PropertyFetch
			|| $node instanceof NullsafePropertyFetch
			|| $node instanceof ArrayDimFetch
		) {
			$this->use($node->var, $function);
		}

		if ($node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef) {
			if ($node->var instanceof ArrayDimFetch) {
				$this->change($node->var, $function);
			}
		}

		if ($node instanceof CallLike && !$node->isPartialFunctionApplication()) {
			foreach ($node->getArgs() as $arg) {
				$this->use($arg->value, $function);
				$this->change($arg->value, $function);
			}
		}
	}

	private function assign(Variable $variable, Expr $value, int $function): void
	{
		if (!is_string($variable->name) || ($value instanceof ConstFetch && $value->name->toLowerString() === 'null')) {
			return;
		}

		$function = $this->holderOf($variable->name, $function);
		$bound = $this->variables[$function][$variable->name] ?? [];
		if (is_array($bound)) {
			$bound[] = $value;
			$this->variables[$function][$variable->name] = $bound;
		} else {
			$this->variables[$function][$variable->name] = self::UNKNOWN;
		}
	}

	private function unknown(Expr $target, int $function): void
	{
		if ($target instanceof Variable && is_string($target->name)) {
			$this->variables[$this->holderOf($target->name, $function)][$target->name] = self::UNKNOWN;
		} elseif ($target instanceof List_) {
			foreach ($target->items as $item) {
				if ($item !== null) {
					$this->unknown($item->value, $function);
				}
			}
		}
	}

	private function change(Expr $expr, int $function): void
	{
		while ($expr instanceof ArrayDimFetch) {
			$expr = $expr->var;
		}

		if ($expr instanceof Variable && is_string($expr->name)) {
			$this->changed[$this->holderOf($expr->name, $function)][$expr->name] = true;
		}
	}

	private function use(Expr $expr, int $function): void
	{
		if ($expr instanceof Variable && is_string($expr->name)) {
			$this->used[$this->holderOf($expr->name, $function)][$expr->name] = true;
		}
	}

}
