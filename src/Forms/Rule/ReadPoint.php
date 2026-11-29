<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Forms\Inference\SyntaxMemo;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\PrettyPrinter\Standard;
use function array_reverse;
use function array_values;
use function count;
use function is_string;
use function spl_object_id;
use function strncmp;
use function strtolower;

/**
 * What the code of the function holding a component read says at the read's point, read syntactically from the
 * statements that certainly ran before it: the statement lists enclosing the read (function body, branch arm, loop
 * body, closure body, …) and, in each, the statements before the one holding the read. A statement inside an earlier
 * branch, loop or closure is not one of them. A closure runs after it was created, so what ran before its creation ran
 * before a read inside it; components are taken as not removed in between, as the shapes are (ruling 2026-11-23).
 */
final class ReadPoint
{

	/**
	 * Whether a statement that certainly ran before the read added the name on the read's receiver
	 * (`$form->addText('x'); … $form['x']`, also in every arm of an `if` with an `else`), also through a variable holding
	 * a container of it (`$c = $form->addContainer('c'); $c->addText('x'); … $form['c']['x']`), with neither the
	 * receiver's variables written nor a child removed in between. Whatever the shape the receiver had before, the name is
	 * there after such an add.
	 *
	 * @param array<Stmt> $fileStmts
	 */
	public static function addedBefore(array $fileStmts, Expr $read, Expr $receiver, string $name): bool
	{
		$point = self::point($fileStmts, $read);
		if ($point === null) {
			return false;
		}

		[$chain, $scopeStmts, $closures, $handedTo, $class] = $point;
		if (!self::seenThrough($closures, $receiver)) {
			return false;
		}

		$readReceiver = self::printed($receiver);
		foreach ($handedTo as [$call]) {
			// A closure handed to the add of the name itself - its factory - runs only once the add did.
			$add = self::addCall($call, $name);
			if (
				$add !== null
				&& isset(self::holders(
					$add->var,
					$scopeStmts,
					$chain,
					$add->getStartFilePos(),
				)[$readReceiver])
			) {
				return true;
			}
		}

		foreach ($chain as [$list, $index]) {
			for ($i = $index - 1; $i >= 0; $i--) {
				$adds = self::certainAdds($list[$i], $name, $class, 0);
				if ($adds === null) {
					continue;
				}

				foreach ($adds as $add) {
					if (!isset(self::holders($add, $scopeStmts, $chain, $add->getStartFilePos())[$readReceiver])) {
						continue 2;
					}
				}

				return !self::changedBetween(
					$scopeStmts,
					$list[$i] instanceof Expression ? $list[$i]->getEndFilePos() : $list[$i]->getStartFilePos(),
					$read->getStartFilePos(),
					$receiver,
					...$adds,
				);
			}
		}

		return false;
	}

	/**
	 * The receivers a statement certainly adds the name to once it completes: an add call (`$r->add…('name', …)…;`,
	 * `$x = $r->add…('name', …)…;`, `$r->addComponent($c, 'name')`), a write of the child (`$r['name'] = $c;`), a call
	 * `$this->m($r)` of a method of the class that cannot be overridden (private, final or of a final class) whose own
	 * statements certainly add it to that parameter and write neither the parameter nor remove a child, and an `if`
	 * with an `else` every arm of which adds it in a statement of its own or leaves the function.
	 *
	 * @return non-empty-list<Expr>|null
	 */
	private static function certainAdds(Stmt $stmt, string $name, ?ClassLike $class, int $depth): ?array
	{
		if ($stmt instanceof Expression) {
			$receiver = self::addedOn($stmt->expr, $name) ?? self::addedByCallee($stmt->expr, $name, $class, $depth);

			return $receiver === null ? null : [$receiver];
		}

		if (!$stmt instanceof If_ || $stmt->else === null) {
			return null;
		}

		$arms = [$stmt->stmts];
		foreach ($stmt->elseifs as $elseif) {
			$arms[] = $elseif->stmts;
		}

		$arms[] = $stmt->else->stmts;
		$receivers = [];
		foreach ($arms as $arm) {
			// An arm leaving the function does not reach the read, unless it returns from a method the read's code called.
			$last = $arm === [] ? null : $arm[count($arm) - 1];
			if (self::leaves($arm) && ($depth === 0 || !$last instanceof Stmt\Return_)) {
				continue;
			}

			$found = null;
			foreach ($arm as $inner) {
				$found = self::certainAdds($inner, $name, $class, $depth) ?? $found;
			}

			if ($found === null) {
				return null;
			}

			foreach ($found as $receiver) {
				$receivers[] = $receiver;
			}
		}

		$printed = [];
		foreach ($receivers as $receiver) {
			$printed[self::printed($receiver)] = $receiver;
		}

		return count($printed) === 1 ? array_values($printed) : null;
	}

	private static function addedByCallee(Expr $expr, string $name, ?ClassLike $class, int $depth): ?Expr
	{
		if (
			$depth >= 3
			|| $class === null
			|| !$expr instanceof MethodCall
			|| !$expr->var instanceof Variable
			|| $expr->var->name !== 'this'
			|| !$expr->name instanceof Identifier
			|| $expr->isFirstClassCallable()
		) {
			return null;
		}

		$method = $class->getMethod($expr->name->toString());
		if (
			$method === null
			|| $method->stmts === null
			|| !($method->isPrivate() || $method->isFinal() || ($class instanceof Stmt\Class_ && $class->isFinal()))
		) {
			return null;
		}

		foreach ($expr->getArgs() as $position => $arg) {
			$param = $method->params[$position] ?? null;
			if (
				$arg->unpack
				|| $arg->name !== null
				|| $param === null
				|| $param->byRef
				|| $param->variadic
				|| !$param->var instanceof Variable
				|| !is_string($param->var->name)
				|| self::writesOf($method->stmts, $param->var->name) !== []
				|| self::subtree($method->stmts)[1]
			) {
				continue;
			}

			$returns = self::subtree($method->stmts)[3];
			foreach (array_values($method->stmts) as $index => $inner) {
				$adds = self::certainAdds($inner, $name, $class, $depth + 1);
				if ($adds !== null && self::printed($adds[0]) === self::printed($param->var)) {
					return $arg->value;
				}

				if (isset($returns[$index])) {
					break;
				}
			}
		}

		return null;
	}

	private static function addedOn(Expr $expr, string $name): ?Expr
	{
		if ($expr instanceof Assign && $expr->var instanceof ArrayDimFetch) {
			return $expr->var->dim instanceof String_ && $expr->var->dim->value === $name ? $expr->var->var : null;
		}

		$add = self::addCall($expr, $name);
		if ($add !== null) {
			return $add->var;
		}

		while ($expr instanceof Assign) {
			$expr = $expr->expr;
		}

		$second = $expr instanceof MethodCall && !$expr->isFirstClassCallable() ? $expr->getArgs()[1] ?? null : null;

		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'addcomponent'
			&& $second instanceof Arg
			&& $second->value instanceof String_
			&& $second->value->value === $name
			? $expr->var
			: null;
	}

	/**
	 * Whether a statement that certainly ran before the read evaluates a throwing component read $matches accepts
	 * unconditionally: the statement's expression, or the value it assigns, is a chain of calls, property and offset
	 * reads ending in it (`$form['x']->getValue();`, `$c = $form['x'];`). A try before the read whose catches all leave
	 * the function and which has no finally counts with its own statements, so a read there proved the component.
	 *
	 * @param array<Stmt> $fileStmts
	 * @param callable(Expr): bool $matches
	 */
	public static function readBefore(array $fileStmts, Expr $read, callable $matches): bool
	{
		$point = self::point($fileStmts, $read);
		if ($point === null) {
			return false;
		}

		foreach ($point[0] as [$list, $index]) {
			for ($i = $index - 1; $i >= 0; $i--) {
				$stmts = [$list[$i]];
				if ($list[$i] instanceof TryCatch) {
					if ($list[$i]->finally !== null) {
						continue;
					}

					foreach ($list[$i]->catches as $catch) {
						if (!self::leaves($catch->stmts)) {
							continue 2;
						}
					}

					$stmts = $list[$i]->stmts;
				}

				foreach ($stmts as $stmt) {
					if ($stmt instanceof Expression && self::evaluates($stmt->expr, $matches)) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * @param callable(Expr): bool $matches
	 */
	private static function evaluates(Expr $expr, callable $matches): bool
	{
		if ($expr instanceof Assign) {
			$expr = $expr->expr;
		}

		while (true) {
			if ($matches($expr)) {
				return true;
			}

			if (
				$expr instanceof MethodCall
				|| $expr instanceof Expr\PropertyFetch
				|| $expr instanceof ArrayDimFetch
			) {
				$expr = $expr->var;

				continue;
			}

			return false;
		}
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private static function leaves(array $stmts): bool
	{
		$last = $stmts === [] ? null : $stmts[count($stmts) - 1];

		return $last instanceof Stmt\Return_
			|| ($last instanceof Expression && ($last->expr instanceof Expr\Throw_ || $last->expr instanceof Expr\Exit_));
	}

	/**
	 * The read a variable is an alias of: its only write in the function is `$v = <read>;`, a statement that certainly
	 * ran before the read, of a component read by literal names on `$this` or on a variable the function never writes
	 * (`$edit = $form['inline_edit']`).
	 *
	 * @param array<Stmt> $fileStmts
	 */
	public static function aliasOf(array $fileStmts, Expr $read, Variable $variable): ?Expr
	{
		if (!is_string($variable->name) || $variable->name === 'this') {
			return null;
		}

		$point = self::point($fileStmts, $read);
		if ($point === null) {
			return null;
		}

		[$chain, $scopeStmts, $closures] = $point;
		if ($closures !== []) {
			return null;
		}

		$writes = self::writesOf($scopeStmts, $variable->name);
		if (count($writes) !== 1 || !$writes[0] instanceof Assign) {
			return null;
		}

		$assign = $writes[0];
		$aliased = $assign->expr;
		$root = self::readRoot($aliased);
		if ($root === null || ($root !== 'this' && self::writesOf($scopeStmts, $root) !== [])) {
			return null;
		}

		return self::ranBefore($chain, $assign) ? $aliased : null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array{list<array{array<Stmt>, int}>, array<Stmt>, list<Closure|ArrowFunction>, list<array{MethodCall, Closure|ArrowFunction}>, ClassLike|null}|null
	 * the enclosing statement lists innermost first, the statements of the function-like (or the file) holding the
	 * read, the closures between them and the read, the calls each of those closures is an argument of, and the class
	 * declaring the function
	 */
	private static function point(array $stmts, Expr $read): ?array
	{
		$position = $read->getStartFilePos();
		$chain = [];
		$closures = [];
		$handedTo = [];
		$scopeStmts = $stmts;
		$list = $stmts;
		$class = null;
		while (true) {
			// The last statement spanning the read: one an extension inserted takes the position of the one it precedes.
			$list = array_values($list);
			$found = self::spanning($list, $position);
			if ($found === null) {
				return null;
			}

			$stmt = $list[$found];
			if ($stmt instanceof FunctionLike || $stmt instanceof ClassLike) {
				$class = $stmt instanceof ClassLike ? $stmt : $class;
				$chain = [];
				$closures = [];
				$handedTo = [];
				$inner = $stmt instanceof ClassLike ? $stmt->stmts : ($stmt->getStmts() ?? []);
				if ($stmt instanceof FunctionLike) {
					$scopeStmts = $inner;
				}

				$list = $inner;

				continue;
			}

			if ($stmt instanceof Namespace_) {
				$list = $stmt->stmts;
				$scopeStmts = $list;

				continue;
			}

			$chain[] = [$list, $found];
			$inner = self::innerList($stmt, $position);
			if ($inner !== null) {
				$list = $inner;

				continue;
			}

			$closure = self::closureAt($stmt, $position);
			if ($closure === null) {
				return [array_reverse($chain), $scopeStmts, $closures, $handedTo, $class];
			}

			$closures[] = $closure;
			$call = self::callHandedTo($stmt, $closure);
			if ($call !== null) {
				$handedTo[] = [$call, $closure];
			}

			if (!$closure instanceof Closure) {
				return [array_reverse($chain), $scopeStmts, $closures, $handedTo, $class];
			}

			$list = $closure->stmts;
		}
	}

	/**
	 * @return Closure|ArrowFunction|null
	 */
	private static function closureAt(Stmt $stmt, int $position): ?Node
	{
		foreach (self::closuresIn($stmt)[0] as $closure) {
			if ($closure->getStartFilePos() <= $position && $position <= $closure->getEndFilePos()) {
				return $closure;
			}
		}

		return null;
	}

	/**
	 * @return array{list<Closure|ArrowFunction>, array<int, MethodCall>}
	 * the closures in the statement in walk order, and per closure the first call it is an argument of
	 */
	private static function closuresIn(Stmt $stmt): array
	{
		return SyntaxMemo::of([$stmt], self::class . '.closures', static function () use ($stmt): array {
			$closures = [];
			$calls = [];
			SyntaxMemo::walk($stmt, static function (Node $node) use (&$closures, &$calls): void {
				if ($node instanceof Closure || $node instanceof ArrowFunction) {
					$closures[] = $node;
				} elseif ($node instanceof MethodCall) {
					foreach ($node->getRawArgs() as $arg) {
						if ($arg instanceof Arg) {
							$calls[spl_object_id($arg->value)] ??= $node;
						}
					}
				}
			});

			return [$closures, $calls];
		});
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private static function callHandedTo(Stmt $stmt, Node $closure): ?MethodCall
	{
		return self::closuresIn($stmt)[1][spl_object_id($closure)] ?? null;
	}

	// A closure between a variable and a read of it sees the variable only as a by-value capture it does not write, or
	// `$this`.

	/**
	 * @param list<Closure|ArrowFunction> $closures
	 */
	private static function seenThrough(array $closures, Expr $receiver): bool
	{
		$root = $receiver;
		while ($root instanceof ArrayDimFetch || $root instanceof MethodCall) {
			$root = $root->var;
		}

		if (!$root instanceof Variable || !is_string($root->name)) {
			return false;
		}

		foreach ($closures as $closure) {
			if ($root->name === 'this') {
				if ($closure->static) {
					return false;
				}

				continue;
			}

			if ($closure instanceof ArrowFunction) {
				foreach ($closure->params as $param) {
					if ($param->var instanceof Variable && $param->var->name === $root->name) {
						return false;
					}
				}

				continue;
			}

			$captured = false;
			foreach ($closure->uses as $use) {
				if ($use->var->name === $root->name && !$use->byRef) {
					$captured = true;
				}
			}

			if (!$captured || self::writesOf($closure->stmts, $root->name) !== []) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return array<Stmt>|null
	 */
	private static function innerList(Stmt $stmt, int $position): ?array
	{
		$lists = [];
		if ($stmt instanceof If_) {
			$lists[] = $stmt->stmts;
			foreach ($stmt->elseifs as $elseif) {
				$lists[] = $elseif->stmts;
			}

			if ($stmt->else !== null) {
				$lists[] = $stmt->else->stmts;
			}
		} elseif (
			$stmt instanceof Foreach_
			|| $stmt instanceof While_
			|| $stmt instanceof Do_
			|| $stmt instanceof For_
			|| $stmt instanceof Block
			|| $stmt instanceof Declare_
		) {
			$lists[] = $stmt->stmts ?? [];
		} elseif ($stmt instanceof TryCatch) {
			$lists[] = $stmt->stmts;
			foreach ($stmt->catches as $catch) {
				$lists[] = $catch->stmts;
			}

			if ($stmt->finally !== null) {
				$lists[] = $stmt->finally->stmts;
			}
		} elseif ($stmt instanceof Switch_) {
			foreach ($stmt->cases as $case) {
				$lists[] = $case->stmts;
			}
		}

		foreach ($lists as $list) {
			if (self::spanning(array_values($list), $position) !== null) {
				return $list;
			}
		}

		return null;
	}

	/**
	 * The last of the statements spanning the position: one an extension inserted takes the position of the one it
	 * precedes.
	 *
	 * @param list<Stmt> $list
	 */
	private static function spanning(array $list, int $position): ?int
	{
		$positions = self::positions($list);
		if ($positions === null) {
			SyntaxMemo::scanned(count($list));
			$found = null;
			foreach ($list as $index => $stmt) {
				if ($stmt->getStartFilePos() <= $position && $position <= $stmt->getEndFilePos()) {
					$found = $index;
				}
			}

			return $found;
		}

		[$starts, $ends] = $positions;
		$low = 0;
		$high = count($starts) - 1;
		$last = null;
		while ($low <= $high) {
			$middle = $low + $high >> 1;
			if ($starts[$middle] <= $position) {
				$last = $middle;
				$low = $middle + 1;
			} else {
				$high = $middle - 1;
			}
		}

		return $last !== null && $position <= $ends[$last] ? $last : null;
	}

	/**
	 * @param list<Stmt> $list
	 * @return array{list<int>, list<int>, array<int, int>}|null
	 * the starts and ends of the statements, and the index of each statement's expression; null where the statements
	 * are not in the order of their positions
	 */
	private static function positions(array $list): ?array
	{
		return SyntaxMemo::of($list, self::class . '.positions', static function () use ($list): ?array {
			SyntaxMemo::scanned(count($list));
			$starts = [];
			$ends = [];
			$expressions = [];
			foreach ($list as $index => $stmt) {
				$starts[] = $stmt->getStartFilePos();
				$ends[] = $stmt->getEndFilePos();
				if ($stmt instanceof Expression) {
					$expressions[spl_object_id($stmt->expr)] ??= $index;
				}

				if ($index > 0 && ($starts[$index] < $starts[$index - 1] || $ends[$index] < $ends[$index - 1])) {
					return null;
				}
			}

			return [$starts, $ends, $expressions];
		});
	}

	// The add call of a statement `$r->add…('name', …)…;` or `$x = $r->add…('name', …)…;`, its chain's root call.
	private static function addCall(Expr $expr, string $name): ?MethodCall
	{
		if ($expr instanceof Assign) {
			$expr = $expr->expr;
		}

		$add = null;
		while ($expr instanceof MethodCall) {
			$add = $expr;
			$expr = $expr->var;
		}

		if (
			$add === null
			|| $add->isFirstClassCallable()
			|| !$add->name instanceof Identifier
			|| strncmp(strtolower($add->name->toString()), 'add', 3) !== 0
		) {
			return null;
		}

		$first = $add->getArgs()[0] ?? null;

		return $first instanceof Arg && $first->value instanceof String_ && $first->value->value === $name ? $add : null;
	}

	/**
	 * The spellings of the object an add's receiver is: itself, and for a variable whose last write before the add is
	 * `$c = $p->addContainer('c');`, a statement that certainly ran before it, also `$p['c']`.
	 *
	 * @param array<Stmt> $scopeStmts
	 * @param list<array{array<Stmt>, int}> $chain
	 * @return array<string, true>
	 */
	private static function holders(Expr $receiver, array $scopeStmts, array $chain, int $before): array
	{
		$holders = [self::printed($receiver) => true];
		if (!$receiver instanceof Variable || !is_string($receiver->name) || $receiver->name === 'this') {
			return $holders;
		}

		$last = null;
		foreach (self::writesOf($scopeStmts, $receiver->name) as $write) {
			if (
				$write->getEndFilePos() < $before
				&& (
					$last === null
					|| $write->getStartFilePos() > $last->getStartFilePos()
				)
			) {
				$last = $write;
			}
		}

		if (!$last instanceof Assign || !self::ranBefore($chain, $last)) {
			return $holders;
		}

		$container = $last->expr;
		if (
			$container instanceof MethodCall
			&& !$container->isFirstClassCallable()
			&& $container->name instanceof Identifier
			&& strtolower($container->name->toString()) === 'addcontainer'
			&& ($container->getArgs()[0] ?? null) instanceof Arg
			&& $container->getArgs()[0]->value instanceof String_
		) {
			$holders[self::printed(new ArrayDimFetch($container->var, $container->getArgs()[0]->value))] = true;
		}

		return $holders;
	}

	/**
	 * @param list<array{array<Stmt>, int}> $chain
	 */
	private static function ranBefore(array $chain, Expr $expr): bool
	{
		foreach ($chain as [$list, $index]) {
			$positions = self::positions(array_values($list));
			if ($positions === null) {
				for ($i = $index - 1; $i >= 0; $i--) {
					if ($list[$i] instanceof Expression && $list[$i]->expr === $expr) {
						return true;
					}
				}

				continue;
			}

			if (($positions[2][spl_object_id($expr)] ?? $index) < $index) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<Stmt> $scopeStmts
	 */
	private static function changedBetween(array $scopeStmts, int $from, int $to, Expr ...$receivers): bool
	{
		$names = [];
		foreach ($receivers as $receiver) {
			SyntaxMemo::walk($receiver, static function (Node $node) use (&$names): void {
				if ($node instanceof Variable && is_string($node->name) && $node->name !== 'this') {
					$names[$node->name] = true;
				}
			});
		}

		foreach (self::subtree($scopeStmts)[2] as [$start, $end, $variable]) {
			if ($start >= $from && $end <= $to && ($variable === null || isset($names[$variable]))) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Every write of the variable in the function-like's own statements: an assignment, a reference, a destructuring,
	 * a foreach binding, a closure's by-reference use.
	 *
	 * @param array<Stmt> $scopeStmts
	 * @return list<Node>
	 */
	private static function writesOf(array $scopeStmts, string $name): array
	{
		return self::subtree($scopeStmts)[0][$name] ?? [];
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array{array<string, list<Node>>, bool, list<array{int, int, string|null}>, array<int, true>}
	 * the writes of each variable in walk order, whether a child is removed, the nodes that remove a child or assign a
	 * variable with their positions and the variable, and the statements holding a return
	 */
	private static function subtree(array $stmts): array
	{
		return SyntaxMemo::of($stmts, self::class . '.subtree', static function () use ($stmts): array {
			$writes = [];
			$removes = false;
			$changes = [];
			$returns = [];
			foreach (array_values($stmts) as $index => $stmt) {
				SyntaxMemo::walk(
					$stmt,
					static function (Node $node) use (&$writes, &$removes, &$changes, &$returns, $index): void {
						if ($node instanceof Stmt\Return_) {
							$returns[$index] = true;
						} elseif (
							$node instanceof Unset_
							|| (
								$node instanceof MethodCall
								&& $node->name instanceof Identifier
								&& strtolower($node->name->toString()) === 'removecomponent'
							)
						) {
							$removes = true;
							$changes[] = [$node->getStartFilePos(), $node->getEndFilePos(), null];
						} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
							foreach (self::boundNames($node->var) as $name) {
								$writes[$name][] = $node;
							}

							if ($node->var instanceof Variable && is_string($node->var->name)) {
								$changes[] = [$node->getStartFilePos(), $node->getEndFilePos(), $node->var->name];
							}
						} elseif ($node instanceof Foreach_) {
							$names = self::boundNames($node->valueVar);
							if ($node->keyVar !== null) {
								$names += self::boundNames($node->keyVar);
							}

							foreach ($names as $name) {
								$writes[$name][] = $node;
							}
						} elseif ($node instanceof Closure) {
							foreach ($node->uses as $use) {
								if ($use->byRef && is_string($use->var->name)) {
									$writes[$use->var->name][] = $node;
								}
							}
						}
					},
				);
			}

			return [$writes, $removes, $changes, $returns];
		});
	}

	/**
	 * @return array<string, string>
	 */
	private static function boundNames(Expr $target): array
	{
		if ($target instanceof Variable) {
			return is_string($target->name) ? [$target->name => $target->name] : [];
		}

		$names = [];
		if (!$target instanceof ArrayDimFetch) {
			SyntaxMemo::walk($target, static function (Node $node) use (&$names): void {
				if ($node instanceof Variable && is_string($node->name)) {
					$names[$node->name] = $node->name;
				}
			});
		}

		return $names;
	}

	// The variable a component read by literal names is rooted at (`$form['a']['b']`, `$this->getComponent('a')`).
	private static function readRoot(Expr $expr): ?string
	{
		while (true) {
			if ($expr instanceof ArrayDimFetch) {
				if (!$expr->dim instanceof String_) {
					return null;
				}

				$expr = $expr->var;

				continue;
			}

			if (
				$expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& strtolower($expr->name->toString()) === 'getcomponent'
				&& count($expr->getArgs()) === 1
				&& $expr->getArgs()[0]->value instanceof String_
			) {
				$expr = $expr->var;

				continue;
			}

			return $expr instanceof Variable && is_string($expr->name) ? $expr->name : null;
		}
	}

	private static function printed(Expr $expr): string
	{
		return (new Standard())->prettyPrintExpr($expr);
	}

}
