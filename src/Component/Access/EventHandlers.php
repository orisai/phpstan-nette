<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function strtolower;

/**
 * The closures and methods of one file used as callables, with the objects on whose events the file registers them.
 */
final class EventHandlers
{

	/** How many variables are followed from a registration to the callable. */
	private const DEPTH = 3;

	private FileBindings $bindings;

	/** @var array<int, list<Expr>> by the position the callable's code starts at */
	private array $callables = [];

	/** @var array<string, int> */
	private array $methods = [];

	/**
	 * @param array<Node> $nodes
	 */
	public function __construct(array $nodes, FileBindings $bindings)
	{
		$this->bindings = $bindings;
		$this->collect($nodes);
	}

	/**
	 * @param int $function the position it starts at in the file
	 * @return list<Expr>|null the objects on whose events it is registered; null for a method that is no callable here
	 */
	public function receiversOf(int $function): ?array
	{
		return $this->callables[$function] ?? null;
	}

	/**
	 * @param array<mixed> $nodes
	 */
	private function collect(array $nodes): void
	{
		foreach ($nodes as $node) {
			if (is_array($node)) {
				$this->collect($node);
			} elseif ($node instanceof ClassLike) {
				$around = $this->methods;
				$this->methods = [];
				foreach ($node->getMethods() as $method) {
					$this->methods[$method->name->toLowerString()] = $method->getStartFilePos();
				}

				$this->collectInside($node);
				$this->methods = $around;
			} elseif ($node instanceof Node) {
				if ($node instanceof Expr) {
					$this->collectExpr($node);
				}

				$this->collectInside($node);
			}
		}
	}

	private function collectInside(Node $node): void
	{
		foreach ($node->getSubNodeNames() as $name) {
			$inner = $node->$name; // @phpstan-ignore property.dynamicName
			if ($inner instanceof Node) {
				$this->collect([$inner]);
			} elseif (is_array($inner)) {
				$this->collect($inner);
			}
		}
	}

	private function collectExpr(Expr $expr): void
	{
		$start = $this->startOf($expr);
		if ($start !== null) {
			$this->callables[$start] ??= [];
		}

		[$event, $handlers] = self::registration($expr);
		if (
			$event instanceof PropertyFetch
			&& $event->name instanceof Identifier
			&& MemberActions::isEvent($event->name->toString())
		) {
			foreach ($handlers as $handler) {
				$this->register($handler, $event->var, 0);
			}
		}
	}

	/**
	 * @return array{Expr|null, list<Expr>} what the expression writes to and what it writes there
	 */
	private static function registration(Expr $expr): array
	{
		if ($expr instanceof Assign || $expr instanceof Coalesce) {
			return [$expr->var instanceof ArrayDimFetch ? $expr->var->var : $expr->var, [$expr->expr]];
		}

		if (
			!$expr instanceof FuncCall
			|| !$expr->name instanceof Name
			|| !in_array($expr->name->toLowerString(), ['array_push', 'array_unshift'], true)
		) {
			return [null, []];
		}

		$arguments = ActionSites::arguments($expr);

		return [$arguments[0] ?? null, array_values(array_slice($arguments, 1))];
	}

	/**
	 * Every callable written in the registered expression is a handler, one a call in it takes and gives back too.
	 */
	private function register(Node $node, Expr $receiver, int $depth): void
	{
		$start = $node instanceof Expr ? $this->startOf($node) : null;
		if ($start !== null) {
			$receivers = $this->callables[$start] ?? [];
			if (!in_array($receiver, $receivers, true)) {
				$this->callables[$start] = [...$receivers, $receiver];
			}

			return;
		}

		if ($node instanceof Variable) {
			$bound = $depth < self::DEPTH ? $this->bindings->of($node) : null;
			foreach (is_array($bound) ? $bound : [] as $value) {
				$this->register($value, $receiver, $depth + 1);
			}

			return;
		}

		foreach ($node->getSubNodeNames() as $name) {
			$inner = $node->$name; // @phpstan-ignore property.dynamicName
			foreach (is_array($inner) ? $inner : [$inner] as $child) {
				if ($child instanceof Node) {
					$this->register($child, $receiver, $depth);
				}
			}
		}
	}

	/**
	 * Where the code of the callable the expression gives starts.
	 */
	private function startOf(Expr $expr): ?int
	{
		if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
			return $expr->getStartFilePos();
		}

		$method = null;
		if ($expr instanceof MethodCall || $expr instanceof StaticCall) {
			$isOwn = $expr instanceof MethodCall ? self::isOwn($expr->var) : self::isOwn($expr->class);
			$method = $isOwn && $expr->isPartialFunctionApplication() && $expr->name instanceof Identifier
				? $expr->name->toString()
				: null;
		} elseif ($expr instanceof Array_ && count($expr->items) === 2) {
			$name = $expr->items[1]->value;
			$method = $name instanceof String_ && self::isOwn($expr->items[0]->value) ? $name->value : null;
		}

		return $method === null ? null : $this->methods[strtolower($method)] ?? null;
	}

	private static function isOwn(Node $object): bool
	{
		if ($object instanceof ClassConstFetch) {
			$object = $object->class;
		}

		return $object instanceof Name
			? in_array($object->toLowerString(), ['self', 'static'], true)
			: $object instanceof Variable && $object->name === 'this';
	}

}
