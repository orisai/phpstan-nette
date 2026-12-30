<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use function array_pop;
use function array_slice;
use function count;
use function is_array;
use function is_string;

/**
 * What a body does with a closure it creates, itself or through the local it assigns it to.
 */
final class ClosureUses
{

	private ?int $enclosing;

	private bool $kept = false;

	private bool $recursive = false;

	/** @var list<string> */
	private array $handedTo = [];

	private function __construct(?int $enclosing)
	{
		$this->enclosing = $enclosing;
	}

	/**
	 * @param array<Node> $stmts
	 * @return array<int, self> by the closure's start offset
	 */
	public static function in(array $stmts): array
	{
		$closures = [];
		$variables = [];
		self::collect($stmts, [], null, $closures, $variables);

		$uses = [];
		foreach ($closures as $start => [$closure, $parents, $enclosing]) {
			$use = new self($enclosing);
			$names = [];
			$queue = [$use->takes($closure, $parents)];
			while ($queue !== []) {
				$name = array_pop($queue);
				if ($name === null || isset($names[$name])) {
					continue;
				}

				$names[$name] = true;
				foreach ($variables[$name] as [$variable, $around]) {
					$queue[] = $use->takes($variable, $around);
				}
			}

			$use->recursive = $names !== [] && (new NodeFinder())->findFirst(
				$closure->getStmts(),
				static fn (Node $node): bool => $node instanceof Variable
					&& is_string($node->name)
					&& isset($names[$node->name]),
			) !== null;
			$uses[$start] = $use;
		}

		return $uses;
	}

	public static function span(CallLike $call): string
	{
		return $call->getStartFilePos() . ':' . $call->getEndFilePos();
	}

	/**
	 * @return int|null the start offset of the closure this one is written in
	 */
	public function getEnclosing(): ?int
	{
		return $this->enclosing;
	}

	/**
	 * Whether the body does more with the closure than call it or hand it to a call.
	 */
	public function isKept(): bool
	{
		return $this->kept;
	}

	/**
	 * Whether the closure may call itself through the local it is assigned to.
	 */
	public function isRecursive(): bool
	{
		return $this->recursive;
	}

	/**
	 * @return list<string> the spans of the calls the closure is handed to
	 */
	public function getHandedTo(): array
	{
		return $this->handedTo;
	}

	/**
	 * Notes what the code around an expression holding the closure does with it.
	 *
	 * @param list<Node> $parents the innermost last
	 * @return string|null the local the closure is assigned to
	 */
	private function takes(Node $value, array $parents): ?string
	{
		$last = count($parents) - 1;
		$parent = $parents[$last] ?? null;
		if ($parent instanceof FuncCall && $parent->name === $value) {
			if ($parent->isPartialFunctionApplication()) {
				return $this->takes($parent, array_slice($parents, 0, -1));
			}

			return null;
		}

		if ($parent instanceof Pipe && $parent->right === $value) {
			return null;
		}

		$around = $parents[$last - 1] ?? null;
		if ($parent instanceof Arg && $around instanceof CallLike && !$around->isPartialFunctionApplication()) {
			$this->handedTo[] = self::span($around);

			return null;
		}

		if ($parent instanceof Assign) {
			if ($parent->var === $value) {
				return null;
			}

			if ($parent->var instanceof Variable && is_string($parent->var->name) && $around instanceof Expression) {
				return $parent->var->name;
			}
		}

		if (
			!$parent instanceof ClosureUse
			&& !$parent instanceof Isset_
			&& !$parent instanceof Unset_
			&& !$parent instanceof Expression
		) {
			$this->kept = true;
		}

		return null;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param list<Node> $parents
	 * @param array<int, array{Closure|ArrowFunction, list<Node>, int|null}> $closures
	 * @param array<string, list<array{Variable, list<Node>}>> $variables
	 */
	private static function collect(
		array $nodes,
		array $parents,
		?int $enclosing,
		array &$closures,
		array &$variables
	): void
	{
		foreach ($nodes as $node) {
			if (is_array($node)) {
				self::collect($node, $parents, $enclosing, $closures, $variables);

				continue;
			}

			if (!$node instanceof Node) {
				continue;
			}

			$inner = $enclosing;
			if ($node instanceof Closure || $node instanceof ArrowFunction) {
				$inner = $node->getStartFilePos();
				$closures[$inner] = [$node, $parents, $enclosing];
			} elseif ($node instanceof Variable && is_string($node->name)) {
				$variables[$node->name][] = [$node, $parents];
			}

			$around = [...$parents, $node];
			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				self::collect([$node->$name], $around, $inner, $closures, $variables);
			}
		}
	}

}
