<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Rule\Effects\Bodies;
use OriPhpstan\Nette\Forms\Rule\Effects\Selection;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Facts\Declaration;
use OriPhpstan\Trace\Facts\StatementPosition;
use OriPhpstan\Trace\Facts\Structure;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\FinalityAnswer;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use function array_reverse;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function strncmp;
use function strtolower;

/**
 * What the code of the function holding a component read says at the read's point, read syntactically from the
 * statements that certainly ran before it in each statement list enclosing the read.
 */
final class ReadPoint
{

	/**
	 * Whether a statement that certainly ran before the read added the name on the read's receiver, also through a variable
	 * holding a container of it, with neither the receiver's variables written nor a child removed in between.
	 *
	 * @param array<Stmt> $fileStmts
	 * @param (callable(VariableEffects, ClassLike|null, string|null): bool)|null $complete completes the scope tier of the body holding the read, so a variable passed by reference in between that a call may write changes the receiver too; a trait method's tier is that of the class the read is in ($context)
	 * @param (callable(ClassLike, string): bool)|null $final
	 */
	public static function addedBefore(
		array $fileStmts,
		Expr $read,
		Expr $receiver,
		string $name,
		?callable $complete = null,
		?callable $final = null,
		?string $context = null
	): bool
	{
		$point = self::point($fileStmts, $read);
		if ($point === null) {
			return false;
		}

		[$chain, $levels, $scope, $closures, $handedTo, $class] = $point;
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
					$scope,
					$levels,
					$add->getStartFilePos(),
				)[$readReceiver])
			) {
				return true;
			}
		}

		foreach ($chain as $position) {
			foreach (self::before($position) as $stmt) {
				$adds = self::certainAdds($stmt, $name, $class, 0, $final);
				if ($adds === null) {
					continue;
				}

				foreach ($adds as $add) {
					if (!isset(self::holders($add, $scope, $levels, $add->getStartFilePos())[$readReceiver])) {
						continue 2;
					}
				}

				return !self::changedBetween(
					$scope,
					$complete !== null ? static fn (VariableEffects $body): bool => $complete($body, $class, $context) : null,
					$context,
					$stmt instanceof Expression ? $stmt->getEndFilePos() : $stmt->getStartFilePos(),
					$read->getStartFilePos(),
					$receiver,
					...$adds,
				);
			}
		}

		return false;
	}

	/**
	 * The receivers a statement certainly adds the name to once it completes: an add call, a write of the child, a call
	 * of a method that cannot be overridden adding it to that parameter, or an `if` with an `else` adding it in every arm.
	 *
	 * @param (callable(ClassLike, string): bool)|null $final tells which methods no subclass overrides
	 * @return non-empty-list<Expr>|null
	 */
	private static function certainAdds(
		Stmt $stmt,
		string $name,
		?ClassLike $class,
		int $depth,
		?callable $final
	): ?array
	{
		if ($stmt instanceof Expression) {
			$receiver = self::addedOn($stmt->expr, $name) ?? self::addedByCallee(
				$stmt->expr,
				$name,
				$class,
				$depth,
				$final,
			);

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
				$found = self::certainAdds($inner, $name, $class, $depth, $final) ?? $found;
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

	/**
	 * @param (callable(ClassLike, string): bool)|null $final
	 */
	private static function addedByCallee(
		Expr $expr,
		string $name,
		?ClassLike $class,
		int $depth,
		?callable $final
	): ?Expr
	{
		if (
			$depth >= 3
			|| $class === null
			|| !$expr instanceof MethodCall
			|| !$expr->var instanceof Variable
			|| $expr->var->name !== 'this'
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
		) {
			return null;
		}

		$method = $class->getMethod($expr->name->toString());
		if (
			$method === null
			|| $method->stmts === null
			|| !(
				$method->isPrivate()
				|| $method->isFinal()
				|| ($class instanceof Stmt\Class_ && $class->isFinal())
				|| ($final !== null && $final($class, $method->name->toString()))
			)
		) {
			return null;
		}

		$facts = Bodies::ofFunction($method);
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
				|| (Selection::writesOf($facts)[$param->var->name] ?? []) !== []
				|| Selection::removesChild($facts)
			) {
				continue;
			}

			$returns = Selection::returnsIn($facts, array_values($method->stmts));
			foreach (array_values($method->stmts) as $index => $inner) {
				$adds = self::certainAdds($inner, $name, $class, $depth + 1, $final);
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
			return ComponentPath::offsetName($expr->var->dim) === $name ? $expr->var->var : null;
		}

		$add = self::addCall($expr, $name);
		if ($add !== null) {
			return $add->var;
		}

		while ($expr instanceof Assign) {
			$expr = $expr->expr;
		}

		$second = $expr instanceof MethodCall && !$expr->isPartialFunctionApplication()
			? $expr->getArgs()[1] ?? null
			: null;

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
	 * Whether a method of the scope's class runs as written: unless a scanned subclass of the closed project overrides it
	 * or a counted test double replaces it, the dependency of the answer recorded on the scope.
	 *
	 * @return (callable(ClassLike, string): bool)|null null outside a class
	 */
	public static function finality(?Finality $finality, Scope $scope): ?callable
	{
		if (!$scope->isInClass()) {
			return null;
		}

		$reflection = $scope->getClassReflection();

		return static fn (ClassLike $class, string $method): bool => $class instanceof Stmt\Class_
			&& DeclaredNames::ofClass($class) === $reflection->getName()
			&& (
				$finality === null
				|| !in_array(
					$finality->ofMethod($reflection, $method, $scope->getFile(), $scope)->getReason(),
					[FinalityAnswer::EXTENDED, FinalityAnswer::DOUBLED, FinalityAnswer::UNKNOWN_DOUBLES],
					true,
				)
			);
	}

	/**
	 * Whether a removal of the name from the read's receiver may have run before the read: one the holding function has
	 * before it, in a loop around it or for a read in a closure anywhere, or one another function of the file makes.
	 *
	 * @param array<Stmt> $fileStmts
	 * @param callable(Expr): bool $container whether an expression of the holding function may be a container
	 */
	public static function maybeRemovedBefore(
		array $fileStmts,
		Expr $read,
		Expr $receiver,
		string $name,
		callable $container
	): bool
	{
		$file = Bodies::ofStatements($fileStmts);
		if ($file === null) {
			return false; // @codeCoverageIgnore the file holding the read has statements
		}

		$point = self::point($fileStmts, $read);
		$holding = $point === null ? null : $point[2];
		$inside = $holding !== null && $holding !== $file ? $holding->getNode() : null;
		$printed = self::printed($receiver);
		foreach (Selection::removedNames($file) as [$removal, $removedFrom, $removed]) {
			if ($inside === null || !self::spans($inside, $removal)) {
				if (
					$removed === $name
					&& ($removedFrom instanceof Variable || self::printed($removedFrom) === $printed)
				) {
					return true;
				}

				continue;
			}

			if (
				($removed === $name || $removed === null)
				&& ($removal->getEndFilePos() < $read->getStartFilePos()
					|| $point[3] !== []
					|| self::inLoopWith($point[1], $removal))
				&& $container($removedFrom)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<array{Structure, Node}> $levels
	 */
	private static function inLoopWith(array $levels, Node $removal): bool
	{
		foreach ($levels as [$structure, $node]) {
			for ($loop = $structure->loopAround($node); $loop !== null; $loop = $structure->loopAround($loop)) {
				if (self::spans($loop, $removal)) {
					return true;
				}
			}
		}

		return false;
	}

	private static function spans(Node $outer, Node $inner): bool
	{
		return $outer->getStartFilePos() <= $inner->getStartFilePos()
			&& $inner->getEndFilePos() <= $outer->getEndFilePos();
	}

	/**
	 * Whether a statement that certainly ran before the read evaluates a throwing component read $matches accepts
	 * unconditionally, as a chain ending in it; a try whose catches all leave the function and with no finally counts too.
	 *
	 * @param array<Stmt> $fileStmts
	 * @param callable(Expr): bool $matches
	 */
	public static function readBefore(array $fileStmts, Expr $read, callable $matches): bool
	{
		$point = self::point($fileStmts, $read);
		if ($point === null) {
			return false; // @codeCoverageIgnore nondeterministic: the tests reach it in some runs only
		}

		foreach ($point[0] as $position) {
			foreach (self::before($position) as $before) {
				$stmts = [$before];
				if ($before instanceof TryCatch) {
					if ($before->finally !== null) {
						continue;
					}

					foreach ($before->catches as $catch) {
						if (!self::leaves($catch->stmts)) {
							continue 2;
						}
					}

					$stmts = $before->stmts;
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
	 * The read a variable is an alias of: its only write in the function is `$v = <read>;`, certainly run before the read,
	 * of a component read by literal names on `$this` or on a variable the function never writes.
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

		[, $levels, $scope, $closures] = $point;
		if ($closures !== []) {
			return null;
		}

		$writes = self::writesOf($scope, $variable->name);
		if (count($writes) !== 1 || !$writes[0] instanceof Assign) {
			return null;
		}

		$assign = $writes[0];
		$aliased = $assign->expr;
		$root = self::readRoot($aliased);
		if ($root === null || ($root !== 'this' && self::writesOf($scope, $root) !== [])) {
			return null;
		}

		return self::ranBefore($levels, $assign) ? $aliased : null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array{list<StatementPosition>, list<array{Structure, Node}>, VariableEffects|null, list<Closure|ArrowFunction>, list<array{MethodCall, Closure|ArrowFunction}>, ClassLike|null}|null
	 * the statements holding the read innermost first, each body on the way outermost first with what of it holds the read
	 * (a closure, the read), the variable effects of the function-like (or the statements no function-like holds) holding
	 * the read, the closures between them and the read, the calls each of those closures is an argument of, and the class
	 * declaring the function
	 */
	private static function point(array $stmts, Expr $read): ?array
	{
		$body = Bodies::ofStatements($stmts);
		$scope = $body;
		$levels = [];
		$closures = [];
		$handedTo = [];
		$class = null;
		while ($body !== null) {
			$structure = $body->structure();
			if ($structure->knows($read)) {
				$levels[] = [$structure, $read];

				return [self::chain($levels), $levels, $scope, $closures, $handedTo, $class];
			}

			$closure = $structure->closureAround($read);
			if ($closure === null) {
				$declaration = self::declarationAround($body, $read);
				if ($declaration === null) {
					return null;
				}

				$levels = [];
				$closures = [];
				$handedTo = [];
				$class = $declaration->getClass();
				$body = $scope = $declaration->effects();

				continue;
			}

			$node = $closure->getNode();
			if (!$node instanceof Closure && !$node instanceof ArrowFunction) {
				return null; // @codeCoverageIgnore closureAround() gives only closures and arrow functions
			}

			if ($closure->getConstantExpression() !== null) {
				// Created where its constant expression is evaluated: nothing of a body ran before it in a known order.
				$levels = [];
				$closures = [];
				$handedTo = [];
				$class = $closure->getClass() ?? $class;
			} elseif ($structure->knows($node)) {
				$levels[] = [$structure, $node];
				$call = Selection::callTaking($body, $node);
				if ($call !== null) {
					$handedTo[] = [$call, $node];
				}
			} else {
				return null; // @codeCoverageIgnore a closure of a body is created in its statements or a constant expression
			}

			$closures[] = $node;
			if (!$node instanceof Closure) {
				return [self::chain($levels), $levels, $scope, $closures, $handedTo, $class];
			}

			$body = $closure->effects();
		}

		return null; // @codeCoverageIgnore the file holding the node has statements, and a declaration's body is never null
	}

	/**
	 * The statements of the innermost body evaluating the node: a function-like's (a closure's own, as it runs where it is
	 * called), else those handed in.
	 *
	 * @param array<Stmt> $stmts
	 */
	public static function structureAround(array $stmts, Node $node): ?Structure
	{
		$body = Bodies::ofStatements($stmts);
		while ($body !== null) {
			$structure = $body->structure();
			if ($structure->knows($node)) {
				return $structure;
			}

			$declaration = $structure->closureAround($node) ?? self::declarationAround($body, $node);
			if ($declaration === null) {
				return null;
			}

			$body = $declaration->effects();
		}

		return null; // @codeCoverageIgnore the file holding the node has statements, and a declaration's body is never null
	}

	/**
	 * The innermost closure whose own body evaluates the node, or the arrow function holding it, created in a body's
	 * statements, with its variable effects and those of the body creating it.
	 *
	 * @param array<Stmt> $stmts
	 * @return array{Closure|ArrowFunction, VariableEffects, VariableEffects}|null
	 */
	public static function closureHolding(array $stmts, Node $node): ?array
	{
		$body = Bodies::ofStatements($stmts);
		$held = null;
		while ($body !== null) {
			$structure = $body->structure();
			if ($structure->knows($node)) {
				return $held;
			}

			$declaration = $structure->closureAround($node) ?? self::declarationAround($body, $node);
			if ($declaration === null) {
				return null;
			}

			$closure = $declaration->getNode();
			$effects = $declaration->effects();
			$held = ($closure instanceof Closure || $closure instanceof ArrowFunction)
				&& $declaration->getConstantExpression() === null
				&& $structure->knows($closure)
				? [$closure, $effects, $body]
				: null;
			if ($closure instanceof ArrowFunction) {
				return $held;
			}

			$body = $effects;
		}

		return null; // @codeCoverageIgnore the file holding the node has statements, and a declaration's body is never null
	}

	/**
	 * @param list<array{Structure, Node}> $levels
	 * @return list<StatementPosition>
	 */
	private static function chain(array $levels): array
	{
		$chain = [];
		foreach (array_reverse($levels) as [$structure, $node]) {
			foreach (array_reverse($structure->chainOf($node)) as $position) {
				$chain[] = $position;
			}
		}

		return $chain;
	}

	/**
	 * The function, method or property hook the body declares whose span holds the node, a method of an anonymous class
	 * included.
	 */
	private static function declarationAround(VariableEffects $body, Node $read): ?Declaration
	{
		$start = $read->getStartFilePos();
		$end = $read->getEndFilePos();
		foreach ($body->declarations() as $declaration) {
			$node = $declaration->getNode();
			if (
				!$node instanceof Closure
				&& !$node instanceof ArrowFunction
				&& $node->getStartFilePos() <= $start
				&& $end <= $node->getEndFilePos()
			) {
				return $declaration;
			}
		}

		return null;
	}

	/**
	 * The statements before the one at the position, nearest first.
	 *
	 * @return list<Stmt>
	 */
	private static function before(StatementPosition $position): array
	{
		$index = $position->getIndex();
		if ($index < 1) {
			return [];
		}

		// @phpstan-ignore property.dynamicName
		$list = $position->getOwner()->{$position->getList()};
		$before = [];
		for ($i = $index - 1; $i >= 0; $i--) {
			$stmt = is_array($list) ? $list[$i] ?? null : null;
			if ($stmt instanceof Stmt) {
				$before[] = $stmt;
			}
		}

		return $before;
	}

	/**
	 * Whether each closure between a variable and a read of it sees the variable only as a by-value capture it does not
	 * write, or as `$this`.
	 *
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

			if (!$captured || self::writesOf(Bodies::ofFunction($closure), $root->name) !== []) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The add call of a statement `$r->add…('name', …)…;` or `$x = $r->add…('name', …)…;`, its chain's root call.
	 */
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
			|| $add->isPartialFunctionApplication()
			|| !$add->name instanceof Identifier
			|| (
				strncmp(strtolower($add->name->toString()), 'add', 3) !== 0
				&& strtolower($add->name->toString()) !== 'createone'
			)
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
	 * @param list<array{Structure, Node}> $levels
	 * @return array<string, true>
	 */
	private static function holders(Expr $receiver, ?VariableEffects $scope, array $levels, int $before): array
	{
		$holders = [self::printed($receiver) => true];
		if (!$receiver instanceof Variable || !is_string($receiver->name) || $receiver->name === 'this') {
			return $holders;
		}

		$last = null;
		foreach (self::writesOf($scope, $receiver->name) as $write) {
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

		if (!$last instanceof Assign || !self::ranBefore($levels, $last)) {
			return $holders;
		}

		$container = $last->expr;
		if (
			$container instanceof MethodCall
			&& !$container->isPartialFunctionApplication()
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
	 * Whether the expression is a statement of one of the enclosing statement lists before the one holding the read
	 * (a statement nested in an earlier statement is not).
	 *
	 * @param list<array{Structure, Node}> $levels
	 */
	private static function ranBefore(array $levels, Expr $expr): bool
	{
		foreach ($levels as [$structure, $node]) {
			if (!$structure->knows($expr)) {
				continue;
			}

			$own = $structure->chainOf($expr);
			$statement = $own[count($own) - 1]->getStatement();
			if (
				$statement instanceof Expression
				&& $statement->expr === $expr
				&& $structure->isEarlierSibling($statement, $node)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param (callable(VariableEffects): bool)|null $complete
	 */
	private static function changedBetween(
		?VariableEffects $scope,
		?callable $complete,
		?string $context,
		int $from,
		int $to,
		Expr ...$receivers
	): bool
	{
		if ($scope === null) {
			return false; // @codeCoverageIgnore point() found the read in a body, which it gives
		}

		$names = [];
		foreach ($receivers as $receiver) {
			foreach (Selection::variablesIn($scope, $receiver) as $name) {
				if ($name !== 'this') {
					$names[$name] = true;
				}
			}
		}

		$bound = Selection::boundByReference($scope);
		foreach ($names as $name => $_) {
			if (isset($bound[$name])) {
				return true;
			}
		}

		[$assigns, $removals] = Selection::changes($scope);
		foreach ($removals as [$start, $end]) {
			if ($start >= $from && $end <= $to) {
				return true;
			}
		}

		// A write in the body of a closure the read is not in is no change of the variable: the closure has its own
		// (captured by reference, the variable is bound and any call may change it).
		foreach ([$assigns, Selection::otherWrites($scope)] as $changes) {
			if (self::changes($changes, $names, $from, $to)) {
				return true;
			}
		}

		// A call between may write a variable passed by reference: asked of the scope tier only when the syntax tier
		// says one may.
		if ($complete === null || !self::changes(Selection::byReferenceWrites($scope), $names, $from, $to)) {
			return false;
		}

		if (!$complete($scope)) {
			return true;
		}

		$scoped = Selection::byReferenceWrites($scope, $context ?? '');

		return self::changes($scoped, $names, $from, $to);
	}

	/**
	 * @param list<array{int, int, string|null, int, int}> $changes
	 * @param array<string, true> $names
	 */
	private static function changes(array $changes, array $names, int $from, int $to): bool
	{
		foreach ($changes as [$start, $end, $variable, $bodyStart, $bodyEnd]) {
			if (
				$start >= $from
				&& $end <= $to
				&& $bodyStart <= $to
				&& $to <= $bodyEnd
				&& ($variable === null || isset($names[$variable]))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<Node>
	 */
	private static function writesOf(?VariableEffects $scope, string $name): array
	{
		return $scope === null ? [] : Selection::writesOf($scope)[$name] ?? [];
	}

	/**
	 * The variable a component read by literal names is rooted at (`$form['a']['b']`, `$this->getComponent('a')`).
	 */
	private static function readRoot(Expr $expr): ?string
	{
		while (true) {
			if ($expr instanceof ArrayDimFetch) {
				if (ComponentPath::offsetName($expr->dim) === null) {
					return null;
				}

				$expr = $expr->var;

				continue;
			}

			if (
				$expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& strtolower($expr->name->toString()) === 'getcomponent'
				&& !$expr->isPartialFunctionApplication()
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
