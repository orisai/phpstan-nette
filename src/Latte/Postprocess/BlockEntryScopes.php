<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use function array_diff;
use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_first;
use function array_keys;
use function array_merge;
use function array_pop;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function strncmp;

/**
 * The variables a compiled template itself assigns before it renders each of its blocks, which Latte hands the block as
 * `get_defined_vars()` of the place: assigned on every way to the block, or on some.
 *
 * @phpstan-type State array{certain: array<string, true>, maybe: array<string, true>}
 * @phpstan-type Entry array{certain: array<string, true>, maybe: array<string, true>, arguments: array<string, true>}
 */
final class BlockEntryScopes
{

	private const INTERNAL_PREFIX = "\u{29F}_";

	/** @var array<string, ClassMethod> */
	private array $methods = [];

	/** @var array<string, list<string>> the methods of the blocks each block renders by name */
	private array $rendered = [];

	/** @var array<int|string, list<string>> the methods of the blocks of an {embed}, by its layer */
	private array $layers = [];

	/** @var array<string, array<int, string>> */
	private array $ownParams;

	/** @var array<string, State> */
	private array $entries = [];

	/** @var array<string, array<string, true>> the arguments every render of the block names, by its method */
	private array $arguments = [];

	/** @var array<string, array<string, true>> the arguments some render of the block names, by its method */
	private array $someArguments = [];

	/** @var list<string> the methods whose entry changed since they were read */
	private array $changed = [];

	/** @var array<string, true> the methods addBlock() registered for the next render of a name not known */
	private array $registered = [];

	/** @var array<string, true> the variables renders of a name not known hand, so any block may have */
	private array $anywhere = [];

	/**
	 * @param array<string, array<int, string>> $ownParams the parameters a {define} declares, by its method
	 */
	private function __construct(Class_ $class, array $ownParams)
	{
		$this->ownParams = $ownParams;
		foreach ($class->getMethods() as $method) {
			if (strncmp($method->name->toString(), 'block', 5) === 0) {
				$this->methods[$method->name->toString()] = $method;
			}
		}

		$this->layers = self::embedLayers($class);
	}

	/**
	 * @param array<Stmt> $main the statements of main(), the head in front
	 * @param array<string, array<int, string>> $ownParams the parameters a {define} declares, by its method
	 * @param bool|null $isMainRun whether main() renders the blocks, not a layout; null where some renders have one
	 * @param list<string> $elsewhere the methods of blocks another template renders in a place of its own
	 * @return array<string, Entry> by the method of the block, `arguments` those only its renders give
	 */
	public static function of(
		Class_ $class,
		array $main,
		array $ownParams,
		?bool $isMainRun = true,
		array $elsewhere = []
	): array
	{
		$scopes = new self($class, $ownParams);
		if ($isMainRun !== false) {
			$scopes->statements($main, self::none());
		}

		// A layout renders the blocks main() would, with the variables of the head only; never one of an {embed}.
		$embedded = array_merge([], ...array_values($scopes->layers));
		$others = [...($isMainRun === true ? [] : self::renderedIn($main)), ...$elsewhere];
		foreach (array_diff($others, $embedded) as $method) {
			$scopes->enter($method, self::none());
		}

		$scopes->settle();
		while (($method = $scopes->unreached()) !== null) {
			$scopes->enter($method, self::none());
			$scopes->settle();
		}

		$assigned = $scopes->someArguments === []
			? []
			: array_fill_keys(self::namesIn([$class, ...$main]), true);
		$entries = [];
		foreach ($scopes->entries as $method => $entry) {
			$entries[$method] = $entry + [
				'arguments' => ($scopes->arguments[$method] ?? [])
					+ array_diff_key($scopes->someArguments[$method] ?? [], $assigned),
			];
		}

		return $entries;
	}

	private function settle(): void
	{
		while ($this->changed !== []) {
			$method = array_pop($this->changed);
			$this->statements(
				$this->methods[$method]->stmts ?? [],
				self::assigned($this->entries[$method], $this->ownParams[$method] ?? []),
			);
		}
	}

	/**
	 * A block nothing in the template is known to render, one no other such block renders first.
	 */
	private function unreached(): ?string
	{
		$unreached = array_diff_key($this->methods, $this->entries);
		$rendered = [];
		foreach ($unreached as $name => $method) {
			foreach ($this->rendered[$name] ??= self::renderedIn($method->stmts ?? []) as $inside) {
				if ($inside !== $name) {
					$rendered[$inside] = true;
				}
			}
		}

		$first = array_diff_key($unreached, $rendered);

		return array_key_first($first !== [] ? $first : $unreached);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return list<string> the methods of the blocks the statements render by name
	 */
	public static function renderedIn(array $stmts): array
	{
		$methods = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, MethodCall::class) as $call) {
			$block = $call->name instanceof Identifier && $call->name->toString() === 'renderBlock'
				? $call->getArgs()[0]->value ?? null
				: null;
			if ($block instanceof String_) {
				$methods[] = BlockMethodName::of($block->value);
			}
		}

		return $methods;
	}

	/**
	 * @return State
	 */
	private static function none(): array
	{
		return ['certain' => [], 'maybe' => []];
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param State|null $state null where no way leads here
	 * @return State|null
	 */
	private function statements(array $stmts, ?array $state): ?array
	{
		foreach ($stmts as $stmt) {
			if ($state === null) {
				return null;
			}

			$state = $this->statement($stmt, $state);
		}

		return $state;
	}

	/**
	 * @param State $state
	 * @return State|null
	 */
	private function statement(Stmt $stmt, array $state): ?array
	{
		if ($stmt instanceof If_) {
			$rest = $this->expression($stmt->cond, $state);
			$after = $this->statements($stmt->stmts, $rest);
			foreach ($stmt->elseifs as $elseif) {
				$rest = $this->expression($elseif->cond, $rest);
				$after = self::joined($after, $this->statements($elseif->stmts, $rest));
			}

			return self::joined($after, $stmt->else === null ? $rest : $this->statements($stmt->else->stmts, $rest));
		}

		if (
			$stmt instanceof Foreach_
			|| $stmt instanceof While_
			|| $stmt instanceof Stmt\For_
			|| $stmt instanceof Stmt\Do_
		) {
			return $this->loop($stmt, $state);
		}

		if ($stmt instanceof Switch_) {
			$state = $this->expression($stmt->cond, $state);
			$after = self::possibly($state, self::namesIn($stmt->cases));
			foreach ($stmt->cases as $case) {
				$this->statements($case->stmts, $after);
			}

			return $after;
		}

		if ($stmt instanceof TryCatch) {
			$after = $this->statements($stmt->stmts, $state);
			$interrupted = self::possibly($state, self::namesIn($stmt->stmts));
			foreach ($stmt->catches as $catch) {
				$after = self::joined($after, $this->statements($catch->stmts, $interrupted));
			}

			if ($stmt->finally === null) {
				return $after;
			}

			$this->statements($stmt->finally->stmts, $interrupted);

			return $this->statements($stmt->finally->stmts, $after);
		}

		if ($stmt instanceof Unset_) {
			foreach ($stmt->vars as $var) {
				if ($var instanceof Variable && is_string($var->name)) {
					unset($state['certain'][$var->name], $state['maybe'][$var->name]);
				}
			}

			return $state;
		}

		foreach (self::children($stmt) as $child) {
			$state = $child instanceof Expr ? $this->expression($child, $state) : $state;
		}

		if (
			$stmt instanceof Return_
			|| $stmt instanceof Stmt\Break_
			|| $stmt instanceof Stmt\Continue_
			|| ($stmt instanceof Expression && $stmt->expr instanceof Expr\Throw_)
		) {
			return null;
		}

		return $stmt instanceof Stmt\Block ? $this->statements($stmt->stmts, $state) : $state;
	}

	/**
	 * @param Foreach_|While_|Stmt\For_|Stmt\Do_ $loop
	 * @param State $state
	 * @return State
	 */
	private function loop(Stmt $loop, array $state): array
	{
		if ($loop instanceof Foreach_) {
			$state = $this->expression($loop->expr, $state);
			$names = [...self::targets($loop->valueVar), ...($loop->keyVar === null ? [] : self::targets(
				$loop->keyVar,
			))];
			$inside = self::assigned(self::possibly($state, self::namesIn($loop->stmts)), $names);
		} else {
			$names = [];
			$head = $loop instanceof Stmt\For_ ? $loop->init : ($loop instanceof While_ ? [$loop->cond] : []);
			foreach ($head as $expr) {
				$state = $this->expression($expr, $state);
			}

			$inside = self::possibly($state, self::namesIn([$loop]));
		}

		$this->statements($loop->stmts, $inside);

		return self::possibly($state, [...$names, ...self::namesIn([$loop])]);
	}

	/**
	 * @param State $state
	 * @return State
	 */
	private function expression(Expr $expr, array $state): array
	{
		if ($expr instanceof Assign || $expr instanceof AssignRef || $expr instanceof AssignOp) {
			return self::assigned($this->expression($expr->expr, $state), self::targets($expr->var));
		}

		if (
			$expr instanceof BinaryOp\BooleanAnd
			|| $expr instanceof BinaryOp\BooleanOr
			|| $expr instanceof BinaryOp\LogicalAnd
			|| $expr instanceof BinaryOp\LogicalOr
			|| $expr instanceof BinaryOp\Coalesce
		) {
			$state = $this->expression($expr->left, $state);

			return self::possibly($state, self::namesIn([$expr->right]));
		}

		if ($expr instanceof Ternary) {
			$state = $this->expression($expr->cond, $state);

			return self::possibly($state, self::namesIn([...($expr->if === null ? [] : [$expr->if]), $expr->else]));
		}

		if ($expr instanceof Match_) {
			return self::possibly($this->expression($expr->cond, $state), self::namesIn($expr->arms));
		}

		if ($expr instanceof ArrowFunction || $expr instanceof Closure) {
			return $state;
		}

		if ($expr instanceof FuncCall && $expr->name instanceof Closure) {
			// The body of an anonymous filtered block, given the variables of its place.
			$this->statements($expr->name->stmts, $state);

			return $state;
		}

		foreach (self::children($expr) as $child) {
			if ($child instanceof Expr) {
				$state = $this->expression($child, $state);
			} elseif ($child instanceof Arg || $child instanceof ArrayItem) {
				$state = $this->expression($child->value, $state);
			}
		}

		if ($expr instanceof MethodCall) {
			$this->call($expr, $state);
		}

		return $expr instanceof FuncCall ? self::assigned($state, self::extracted($expr)) : $state;
	}

	/**
	 * @param State $state
	 */
	private function call(MethodCall $call, array $state): void
	{
		if (
			!$call->var instanceof Variable
			|| $call->var->name !== 'this'
			|| !$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
		) {
			return;
		}

		$name = $call->name->toString();
		$args = $call->getArgs();
		if ($name === 'enterBlockLayer') {
			$layer = ($args[0] ?? null) !== null && $args[0]->value instanceof Int_ ? $args[0]->value->value : null;
			foreach ($this->layers[$layer ?? ''] ?? [] as $method) {
				$this->enter($method, $state);
			}
		} elseif ($name === 'addBlock') {
			$this->registered = $this->methodsNamedIn($args);
		} elseif ($name === 'renderBlock') {
			$handed = isset($args[1]) ? self::handed($args[1]->value, $state) : self::none();
			$arguments = isset($args[1]) ? self::handed($args[1]->value, self::none())['certain'] : [];
			$block = $args[0]->value ?? null;
			if ($block instanceof String_) {
				$this->enter(BlockMethodName::of($block->value), $handed, $arguments);

				return;
			}

			foreach ($this->registered as $method => $_) {
				$this->enter($method, $handed, $arguments);
			}

			// A name not known may be of any block, which then has the variables on some ways.
			if ($this->registered === []) {
				$this->anywhere += $handed['certain'] + $handed['maybe'];
				foreach ($this->entries as $method => $entry) {
					$this->enter($method, $entry, $this->arguments[$method]);
				}
			}

			$this->registered = [];
		}
	}

	/**
	 * @param State $state
	 * @param array<string, true> $arguments
	 */
	private function enter(string $method, array $state, array $arguments = []): void
	{
		if (!isset($this->methods[$method])) {
			return;
		}

		if ($arguments !== []) {
			$this->someArguments[$method] = ($this->someArguments[$method] ?? []) + $arguments;
		}

		$this->arguments[$method] = array_intersect_key($this->arguments[$method] ?? $arguments, $arguments);
		$known = $this->entries[$method] ?? null;
		$joined = self::possibly(self::joined($known, $state) ?? $state, array_keys($this->anywhere));
		if ($joined === $known) {
			return;
		}

		$this->entries[$method] = $joined;
		if (!in_array($method, $this->changed, true)) {
			$this->changed[] = $method;
		}
	}

	/**
	 * @param array<Arg> $args
	 * @return array<string, true>
	 */
	private function methodsNamedIn(array $args): array
	{
		$named = [];
		$callables = isset($args[2]) && $args[2]->value instanceof Array_ ? $args[2]->value->items : [];
		foreach ($callables as $item) {
			$callable = $item->value;
			$name = null;
			if ($callable instanceof MethodCall && $callable->name instanceof Identifier) {
				$name = $callable->name->toString();
			} elseif ($callable instanceof Array_ && ($callable->items[1]->value ?? null) instanceof String_) {
				$name = $callable->items[1]->value->value;
			} elseif ($callable instanceof String_) {
				$name = $callable->value;
			}

			if ($name !== null && isset($this->methods[$name])) {
				$named[$name] = true;
			}
		}

		return $named;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return list<string> the names of the arguments the statements render blocks with
	 */
	public static function argumentsIn(array $stmts): array
	{
		$names = [];
		foreach ((new NodeFinder())->findInstanceOf($stmts, MethodCall::class) as $call) {
			$variables = $call->name instanceof Identifier && $call->name->toString() === 'renderBlock'
				? $call->getArgs()[1]->value ?? null
				: null;
			if ($variables !== null) {
				$names = [...$names, ...array_keys(self::handed($variables, self::none())['certain'])];
			}
		}

		return $names;
	}

	/**
	 * @param State $state the variables of the place
	 * @return State those a render hands: its named arguments and, where it hands them, the variables of its place
	 */
	private static function handed(Expr $variables, array $state): array
	{
		$arguments = $variables instanceof BinaryOp\Plus ? $variables->left : $variables;
		$scope = $variables instanceof BinaryOp\Plus ? $variables->right : $variables;
		$isScopeHanded = $scope instanceof FuncCall
			&& $scope->name instanceof Name
			&& $scope->name->toString() === 'get_defined_vars';

		return self::assigned(
			$isScopeHanded ? $state : self::none(),
			$arguments instanceof Array_ ? self::keys($arguments) : [],
		);
	}

	/**
	 * @return list<string>
	 */
	private static function keys(Array_ $array): array
	{
		$keys = [];
		foreach ($array->items as $item) {
			if ($item->key instanceof String_) {
				$keys[] = $item->key->value;
			}
		}

		return $keys;
	}

	/**
	 * The names `{default}` gives where they are not defined.
	 *
	 * @return list<string>
	 */
	private static function extracted(FuncCall $call): array
	{
		$array = $call->name instanceof Name && $call->name->toString() === 'extract' && !$call->isPartialFunctionApplication()
			? $call->getArgs()[0]->value ?? null
			: null;

		return $array instanceof Array_ ? self::keys($array) : [];
	}

	/**
	 * @param State|null $a
	 * @param State|null $b
	 * @return State|null
	 */
	private static function joined(?array $a, ?array $b): ?array
	{
		if ($a === null || $b === null) {
			return $a ?? $b;
		}

		$certain = array_intersect_key($a['certain'], $b['certain']);

		return [
			'certain' => $certain,
			'maybe' => array_diff_key($a['maybe'] + $b['maybe'] + $a['certain'] + $b['certain'], $certain),
		];
	}

	/**
	 * @param State $state
	 * @param array<string> $names
	 * @return State
	 */
	private static function assigned(array $state, array $names): array
	{
		foreach ($names as $name) {
			if (strncmp($name, self::INTERNAL_PREFIX, 3) !== 0) {
				$state['certain'][$name] = true;
				unset($state['maybe'][$name]);
			}
		}

		return $state;
	}

	/**
	 * @param State $state
	 * @param list<string> $names
	 * @return State
	 */
	private static function possibly(array $state, array $names): array
	{
		return self::joined($state, self::assigned($state, $names)) ?? $state;
	}

	/**
	 * The variables the nodes assign, a closure's own left out.
	 *
	 * @param array<Node> $nodes
	 * @return list<string>
	 */
	public static function namesIn(array $nodes): array
	{
		$names = [];
		self::addNamesIn($nodes, $names);

		return $names;
	}

	/**
	 * @param array<Node> $nodes
	 * @param list<string> $names
	 */
	private static function addNamesIn(array $nodes, array &$names): void
	{
		foreach ($nodes as $node) {
			$added = [];
			if ($node instanceof Closure || $node instanceof ArrowFunction) {
				continue;
			}

			if ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
				$added = self::targets($node->var);
			} elseif ($node instanceof Foreach_) {
				$added = [
					...self::targets($node->valueVar),
					...($node->keyVar === null ? [] : self::targets($node->keyVar)),
				];
			} elseif ($node instanceof FuncCall) {
				$added = self::extracted($node);
			}

			foreach ($added as $name) {
				$names[] = $name;
			}

			if (!$node instanceof Variable && !$node instanceof Name && !$node instanceof Node\Scalar) {
				self::addNamesIn(self::children($node), $names);
			}
		}
	}

	/**
	 * @return list<string> the variables an assignment to the expression defines
	 */
	private static function targets(Expr $target): array
	{
		if ($target instanceof Variable) {
			return is_string($target->name) ? [$target->name] : [];
		}

		if ($target instanceof Expr\ArrayDimFetch) {
			return self::targets($target->var);
		}

		$names = [];
		foreach ($target instanceof List_ || $target instanceof Array_ ? $target->items : [] as $item) {
			$names = $item === null ? $names : [...$names, ...self::targets($item->value)];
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

	/**
	 * @return array<int|string, list<string>> the methods of the blocks of an {embed}, by its layer
	 */
	public static function embedLayers(Class_ $class): array
	{
		$layers = [];
		foreach ($class->getConstants() as $constants) {
			foreach ($constants->consts as $const) {
				if (
					!in_array(
						$const->name->toString(),
						['Blocks', 'BLOCKS'],
						true,
					)
					|| !$const->value instanceof Array_
				) {
					continue;
				}

				$next = 0;
				foreach ($const->value->items as $item) {
					$layer = $item->key instanceof Int_ ? $item->key->value : $next;
					if ($item->key !== null && !$item->key instanceof Int_) {
						continue;
					}

					$next = $layer + 1;
					foreach ($layer > 0 && $item->value instanceof Array_ ? $item->value->items : [] as $block) {
						if ($block->value instanceof String_) {
							$layers[$layer][] = $block->value->value;
						} elseif (
							$block->value instanceof Array_
							&& ($block->value->items[0]->value ?? null) instanceof String_
						) {
							$layers[$layer][] = $block->value->items[0]->value->value;
						}
					}
				}
			}
		}

		return $layers;
	}

}
