<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Summary;

use OriPhpstan\Nette\Tracing\Ir\Arm;
use OriPhpstan\Nette\Tracing\Ir\Branch;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Jump;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Ir\Loop;
use OriPhpstan\Nette\Tracing\Ir\MagicCall;
use OriPhpstan\Nette\Tracing\Ir\Node;
use OriPhpstan\Nette\Tracing\Ir\PropertyAccess;
use OriPhpstan\Nette\Tracing\Ir\TryNode;
use PhpParser\Node as AstNode;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\InlineHTML;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use function array_merge;
use function array_slice;
use function array_splice;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function strtolower;

/**
 * @internal
 */
final class SummaryBuilder
{

	private const PIPED_CALL = 'orisaiPipedCall';

	// The most items of an array literal a foreach is unrolled over.
	private const UNROLLED_ITEMS = 8;

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	public static function build($node): MethodSummary
	{
		$stmts = $node instanceof ArrowFunction
			? [new Expression($node->expr, $node->expr->getAttributes())]
			: ($node->stmts ?? []);

		$closures = [];
		$program = self::statements($stmts, $closures);

		/** @var list<MethodCall|StaticCall> $calls */
		$calls = (new NodeFinder())->find(
			$stmts,
			static fn (AstNode $candidate): bool => $candidate instanceof MethodCall || $candidate instanceof StaticCall,
		);

		$body = $node instanceof ArrowFunction ? $node->expr : new Block($stmts);

		return new MethodSummary(
			$program,
			$closures,
			$calls,
			self::yields($body),
			BodyNodes::find([$body], static fn (AstNode $candidate): bool => $candidate instanceof Goto_, true) !== [],
		);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param list<Closure|ArrowFunction> $closures
	 * @return list<Node>
	 */
	private static function statements(array $stmts, array &$closures): array
	{
		$program = [];
		foreach ($stmts as $stmt) {
			foreach (self::statement($stmt, $closures) as $node) {
				$program[] = $node;
			}
		}

		return $program;
	}

	/**
	 * @param list<Closure|ArrowFunction> $closures
	 * @return list<Node>
	 */
	private static function statement(Stmt $stmt, array &$closures): array
	{
		if ($stmt instanceof If_) {
			$program = self::evaluated($stmt->cond, $closures);
			$arms = [new Arm($stmt->cond, self::statements($stmt->stmts, $closures))];
			foreach ($stmt->elseifs as $elseif) {
				$test = self::evaluated($elseif->cond, $closures);
				$arms[] = new Arm($elseif->cond, self::statements($elseif->stmts, $closures), false, $test);
			}

			$arms[] = new Arm(null, $stmt->else === null ? [] : self::statements($stmt->else->stmts, $closures));
			$program[] = new Branch(Branch::KIND_IF, $arms);

			return $program;
		}

		if ($stmt instanceof Switch_) {
			$program = self::evaluated($stmt->cond, $closures);
			$arms = [];
			$default = null;
			$caseCount = count($stmt->cases);
			foreach ($stmt->cases as $index => $case) {
				$body = self::statements($case->stmts, $closures);
				$fallsThrough = $index < $caseCount - 1 && !self::endsArm($case->stmts);
				if ($case->cond === null) {
					$default = new Arm(null, $body, $fallsThrough);

					continue;
				}

				$arms[] = new Arm(
					new Equal($stmt->cond, $case->cond, $case->getAttributes()),
					$body,
					$fallsThrough,
					self::calls($case->cond, $closures),
				);
			}

			$arms[] = $default ?? new Arm(null, []);
			$program[] = new Branch(Branch::KIND_SWITCH, $arms);

			return $program;
		}

		if ($stmt instanceof For_) {
			$program = [];
			foreach (array_merge($stmt->init, $stmt->cond) as $expr) {
				$program = array_merge($program, self::evaluated($expr, $closures));
			}

			$body = self::statements($stmt->stmts, $closures);
			foreach ($stmt->loop as $expr) {
				$body = array_merge($body, self::calls($expr, $closures));
			}

			$program[] = new Loop($body, false);

			return $program;
		}

		if ($stmt instanceof Foreach_) {
			$program = self::iterated(self::calls($stmt->expr, $closures), $stmt->expr);
			$program[] = self::magic($stmt->expr, 'getIterator');
			$program[] = self::magic($stmt->expr, 'rewind');
			$program[] = self::magic($stmt->expr, 'valid');
			$program[] = self::maybe([
				self::magic($stmt->expr, 'current'),
				self::magic($stmt->expr, 'key'),
				self::magic($stmt->expr, 'next'),
			], []);
			if (self::yields($stmt->expr)) {
				$program[] = self::mayStop();
			}

			$program[] = new Leaf(new Expression($stmt->expr, $stmt->expr->getAttributes()));
			$program[] = new Loop(
				self::statements($stmt->stmts, $closures),
				false,
				self::variableNames([$stmt->keyVar, $stmt->valueVar]),
				$stmt->valueVar instanceof Variable
					&& is_string($stmt->valueVar->name)
					&& !$stmt->byRef
					&& !$stmt->expr instanceof Array_
					? [$stmt->valueVar->name, $stmt->expr]
					: null,
				$stmt->expr instanceof Array_ ? $stmt->expr : null,
				self::unrolled($stmt),
			);

			return $program;
		}

		if ($stmt instanceof While_) {
			$program = self::evaluated($stmt->cond, $closures);
			$program[] = new Loop(self::statements($stmt->stmts, $closures), false);

			return $program;
		}

		if ($stmt instanceof Do_) {
			$body = array_merge(self::statements($stmt->stmts, $closures), self::evaluated($stmt->cond, $closures));

			return [new Loop($body, true)];
		}

		if ($stmt instanceof TryCatch) {
			$catches = [];
			$types = [];
			foreach ($stmt->catches as $catch) {
				$catches[] = self::statements($catch->stmts, $closures);
				$names = [];
				foreach ($catch->types as $type) {
					$names[] = $type->toString();
				}

				$types[] = $names;
			}

			return [
				new TryNode(
					self::statements($stmt->stmts, $closures),
					$catches,
					$stmt->finally === null ? null : self::statements($stmt->finally->stmts, $closures),
					$types,
				),
			];
		}

		if ($stmt instanceof Block) {
			return self::statements($stmt->stmts, $closures);
		}

		if ($stmt instanceof Declare_) {
			return self::statements($stmt->stmts ?? [], $closures);
		}

		if ($stmt instanceof Break_ || $stmt instanceof Continue_) {
			$levels = $stmt->num instanceof Int_ ? $stmt->num->value : 1;

			return [new Jump($stmt instanceof Break_ ? Jump::BREAK : Jump::CONTINUE, $levels)];
		}

		if (
			$stmt instanceof Function_
			|| $stmt instanceof ClassLike
			|| $stmt instanceof Nop
			|| $stmt instanceof InlineHTML
		) {
			return [];
		}

		$program = [];
		foreach (self::expressionsOf($stmt) as $expr) {
			// unset() of an element calls offsetUnset() alone, it does not read the element.
			if ($stmt instanceof Unset_ && $expr instanceof Expr\ArrayDimFetch) {
				$program = array_merge(
					$program,
					self::calls($expr->var, $closures),
					self::calls($expr->dim, $closures),
				);
				$program[] = self::magic($expr->var, 'offsetUnset', [$expr->dim]);

				continue;
			}

			$program = array_merge($program, self::calls($expr, $closures));
			if ($stmt instanceof Echo_) {
				$program[] = self::magic($expr, '__toString');
			}
		}

		if (self::yields($stmt)) {
			$program[] = self::mayStop();
		}

		$program[] = new Leaf($stmt);

		if ($stmt instanceof Return_) {
			$program[] = new Jump(Jump::RETURN);
		} elseif ($stmt instanceof Expression && $stmt->expr instanceof Throw_) {
			$program[] = new Jump(Jump::THROW, 1, self::thrownClass($stmt->expr));
		} elseif ($stmt instanceof Expression && $stmt->expr instanceof Exit_) {
			$program[] = new Jump(Jump::EXIT);
		}

		return $program;
	}

	/**
	 * @param array<AstNode|null> $targets
	 * @return list<string>
	 */
	private static function variableNames(array $targets): array
	{
		$names = [];
		foreach ($targets as $target) {
			if ($target instanceof Variable && is_string($target->name)) {
				$names[] = $target->name;
			} elseif ($target instanceof List_ || $target instanceof Array_) {
				$items = [];
				foreach ($target->items as $item) {
					$items[] = $item === null ? null : $item->value;
				}

				$names = array_merge($names, self::variableNames($items));
			}
		}

		return $names;
	}

	// A condition or a loop header: its calls, then the expression itself as a statement a domain reads, as it is
	// evaluated before the code it decides.

	/**
	 * @param list<Closure|ArrowFunction> $closures
	 * @return list<Node>
	 */
	private static function evaluated(Expr $expr, array &$closures): array
	{
		$program = self::calls($expr, $closures);
		if (self::yields($expr)) {
			$program[] = self::mayStop();
		}

		$program[] = new Leaf(new Expression($expr, $expr->getAttributes()));

		return $program;
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private static function endsArm(array $stmts): bool
	{
		$last = $stmts[count($stmts) - 1] ?? null;

		return $last instanceof Break_
			|| $last instanceof Continue_
			|| $last instanceof Return_
			|| ($last instanceof Expression && ($last->expr instanceof Throw_ || $last->expr instanceof Exit_));
	}

	/**
	 * @return array<Expr>
	 */
	private static function expressionsOf(Stmt $stmt): array
	{
		if ($stmt instanceof Expression) {
			return [$stmt->expr];
		}

		if ($stmt instanceof Return_) {
			return $stmt->expr === null ? [] : [$stmt->expr];
		}

		if ($stmt instanceof Echo_) {
			return $stmt->exprs;
		}

		if ($stmt instanceof Unset_) {
			return $stmt->vars;
		}

		if ($stmt instanceof Static_) {
			$exprs = [];
			foreach ($stmt->vars as $var) {
				if ($var->default !== null) {
					$exprs[] = $var->default;
				}
			}

			return $exprs;
		}

		return [];
	}

	// The calls of an expression in evaluation order; an operand that may not be evaluated is a branch of its own.

	/**
	 * @param list<Closure|ArrowFunction> $closures
	 * @return list<Node>
	 */
	private static function calls(?AstNode $expr, array &$closures): array
	{
		if ($expr === null) {
			return [];
		}

		if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
			$closures[] = $expr;

			return [];
		}

		if ($expr instanceof New_ && $expr->class instanceof ClassLike) {
			$program = self::callsOfList($expr->args, $closures);
			$program[] = new CallSite($expr);

			return $program;
		}

		if ($expr instanceof Ternary) {
			$program = self::calls($expr->cond, $closures);
			$program[] = self::maybe(
				$expr->if === null ? [] : self::calls($expr->if, $closures),
				self::calls($expr->else, $closures),
			);

			return $program;
		}

		if (
			$expr instanceof Coalesce
			|| $expr instanceof BooleanAnd
			|| $expr instanceof BooleanOr
			|| $expr instanceof LogicalAnd
			|| $expr instanceof LogicalOr
		) {
			$program = self::calls($expr->left, $closures);
			$program[] = self::maybe(self::calls($expr->right, $closures), []);

			return $program;
		}

		if ($expr instanceof AssignCoalesce) {
			$program = self::calls($expr->var, $closures);
			$assigned = self::calls($expr->expr, $closures);
			if ($expr->var instanceof PropertyFetch && $expr->var->name instanceof Identifier) {
				$assigned[] = new PropertyAccess($expr->var, true, $expr->expr);
			}

			$program[] = self::maybe($assigned, []);

			return $program;
		}

		if ($expr instanceof Match_) {
			$program = self::calls($expr->cond, $closures);
			$arms = [];
			$default = null;
			foreach ($expr->arms as $arm) {
				$body = self::calls($arm->body, $closures);
				if ($arm->body instanceof Throw_) {
					$body[] = new Jump(Jump::THROW, 1, self::thrownClass($arm->body));
				}

				if ($arm->conds === null) {
					$default = new Arm(null, $body);

					continue;
				}

				foreach ($arm->conds as $cond) {
					$arms[] = new Arm(
						new Identical($expr->cond, $cond, $cond->getAttributes()),
						$body,
						false,
						self::calls($cond, $closures),
					);
				}
			}

			$arms[] = $default ?? new Arm(null, [new Jump(Jump::THROW)]);
			$program[] = new Branch(Branch::KIND_MATCH, $arms);

			return $program;
		}

		if (
			($expr instanceof Assign || $expr instanceof AssignOp)
			&& $expr->var instanceof PropertyFetch
			&& $expr->var->name instanceof Identifier
		) {
			$program = array_merge(self::calls($expr->var->var, $closures), self::calls($expr->expr, $closures));
			if ($expr instanceof AssignOp) {
				$program[] = new PropertyAccess($expr->var, false);
			}

			$program[] = new PropertyAccess($expr->var, true, $expr instanceof Assign ? $expr->expr : null);

			return $program;
		}

		if ($expr instanceof YieldFrom) {
			return self::iterated(self::calls($expr->expr, $closures), $expr->expr);
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& in_array(
				strtolower($expr->name->toString()),
				['iterator_to_array', 'iterator_count', 'iterator_apply'],
				true,
			)
			&& !$expr->isPartialFunctionApplication()
			&& isset($expr->getArgs()[0])
		) {
			$iterated = $expr->getArgs()[0]->value;
			$program = self::iterated(self::calls($iterated, $closures), $iterated);
			foreach (array_slice($expr->getArgs(), 1) as $arg) {
				$program = array_merge($program, self::calls($arg->value, $closures));
			}

			$program[] = new CallSite($expr);

			return $program;
		}

		if ($expr instanceof Pipe) {
			$program = array_merge(self::calls($expr->left, $closures), self::calls($expr->right, $closures));
			$program[] = new CallSite(self::piped($expr));

			return $program;
		}

		if ($expr instanceof Assign && $expr->var instanceof Expr\ArrayDimFetch) {
			$program = array_merge(
				self::calls($expr->var->var, $closures),
				self::calls($expr->var->dim, $closures),
				self::calls($expr->expr, $closures),
			);
			$program[] = self::magic($expr->var->var, 'offsetSet', [$expr->var->dim, $expr->expr]);

			return $program;
		}

		if ($expr instanceof Expr\Isset_) {
			$program = [];
			foreach ($expr->vars as $var) {
				if ($var instanceof Expr\ArrayDimFetch) {
					$program = array_merge(
						$program,
						self::calls($var->var, $closures),
						self::calls($var->dim, $closures),
					);
					$program[] = self::magic($var->var, 'offsetExists', [$var->dim]);
				} else {
					$program = array_merge($program, self::calls($var, $closures));
				}
			}

			return $program;
		}

		if ($expr instanceof NullsafeMethodCall || (($expr instanceof MethodCall) && self::shortCircuits($expr->var))) {
			$guarded = self::calls($expr->name, $closures);
			$guarded = array_merge($guarded, self::callsOfList($expr->args, $closures));
			if (!$expr->isPartialFunctionApplication()) {
				$guarded[] = new CallSite($expr);
			}

			$program = self::calls($expr->var, $closures);
			$program[] = new Branch(Branch::KIND_EXPRESSION, [
				new Arm(
					$expr instanceof NullsafeMethodCall
						? new NotIdentical($expr->var, new ConstFetch(new Name('null')), $expr->getAttributes())
						: null,
					$guarded,
				),
				new Arm(null, []),
			]);

			return $program;
		}

		$program = [];
		foreach ($expr->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $expr->$name;
			if ($sub instanceof AstNode) {
				$program = array_merge($program, self::calls($sub, $closures));
			} elseif (is_array($sub)) {
				$program = array_merge($program, self::callsOfList($sub, $closures));
			}
		}

		if (
			(
				($expr instanceof MethodCall || $expr instanceof StaticCall || $expr instanceof FuncCall)
				&& !$expr->isPartialFunctionApplication()
			)
			|| $expr instanceof New_
		) {
			$program[] = new CallSite($expr);
		} elseif (
			($expr instanceof PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch)
			&& $expr->name instanceof Identifier
		) {
			$program[] = new PropertyAccess($expr, false);
		} elseif ($expr instanceof Expr\ArrayDimFetch) {
			$program[] = self::magic($expr->var, 'offsetGet', [$expr->dim]);
		} elseif ($expr instanceof Expr\Cast\String_ || $expr instanceof Expr\Print_) {
			$program[] = self::magic($expr->expr, '__toString');
		} elseif ($expr instanceof Expr\BinaryOp\Concat) {
			$program[] = self::magic($expr->left, '__toString');
			$program[] = self::magic($expr->right, '__toString');
		} elseif ($expr instanceof Expr\AssignOp\Concat) {
			$program[] = self::magic($expr->expr, '__toString');
		} elseif ($expr instanceof AstNode\Scalar\InterpolatedString) {
			foreach ($expr->parts as $part) {
				if ($part instanceof Expr) {
					$program[] = self::magic($part, '__toString');
				}
			}
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& in_array(strtolower($expr->name->toString()), ['count', 'sizeof'], true)
			&& !$expr->isPartialFunctionApplication()
			&& isset($expr->getArgs()[0])
		) {
			array_splice($program, count($program) - 1, 0, [self::magic($expr->getArgs()[0]->value, 'count')]);
		}

		return $program;
	}

	// A method PHP calls on the value by itself, run when its class declares it.

	/**
	 * @param array<Expr|null> $arguments
	 */
	private static function magic(Expr $receiver, string $method, array $arguments = []): MagicCall
	{
		$args = [];
		foreach ($arguments as $argument) {
			$args[] = new Arg($argument ?? new ConstFetch(new Name('null')), false, false, $receiver->getAttributes());
		}

		return new MagicCall(new MethodCall($receiver, new Identifier($method), $args, $receiver->getAttributes()));
	}

	// `$value |> $callable` calls the callable with the value: a first-class callable as the call it names, anything
	// else as an invocation of the value.

	/**
	 * @return MethodCall|StaticCall|FuncCall
	 */
	public static function piped(Pipe $pipe): Expr
	{
		$piped = $pipe->getAttribute(self::PIPED_CALL);
		if ($piped instanceof MethodCall || $piped instanceof StaticCall || $piped instanceof FuncCall) {
			return $piped;
		}

		$args = [new Arg($pipe->left, false, false, $pipe->left->getAttributes())];
		$right = $pipe->right;
		$attributes = $pipe->getAttributes();
		if ($right instanceof MethodCall && $right->isPartialFunctionApplication()) {
			$piped = new MethodCall($right->var, $right->name, $args, $attributes);
		} elseif ($right instanceof StaticCall && $right->isPartialFunctionApplication()) {
			$piped = new StaticCall($right->class, $right->name, $args, $attributes);
		} elseif ($right instanceof FuncCall && $right->isPartialFunctionApplication()) {
			$piped = new FuncCall($right->name, $args, $attributes);
		} else {
			$piped = new FuncCall($right, $args, $attributes);
		}

		$pipe->setAttribute(self::PIPED_CALL, $piped);

		return $piped;
	}

	// The class a `throw new Class(…)` throws.
	private static function thrownClass(Throw_ $throw): ?string
	{
		return $throw->expr instanceof New_ && $throw->expr->class instanceof Name
			&& !in_array(strtolower($throw->expr->class->toString()), ['self', 'static', 'parent'], true)
			? $throw->expr->class->toString()
			: null;
	}

	// A generator suspended at a yield may never be resumed: the statement holding the yield may be where it stops.
	private static function mayStop(): Branch
	{
		return self::maybe([new Jump(Jump::RETURN)], []);
	}

	private static function yields(AstNode $node): bool
	{
		return BodyNodes::find(
			[$node],
			static fn (AstNode $candidate): bool => $candidate instanceof Yield_ || $candidate instanceof YieldFrom,
			true,
		) !== [];
	}

	// The call a program evaluating an iterated expression ends with is iterated there.

	/**
	 * @param list<Node> $program
	 * @return list<Node>
	 */
	private static function iterated(array $program, Expr $expr): array
	{
		foreach ($program as $index => $node) {
			if ($node instanceof CallSite && $node->getCall() === $expr) {
				$program[$index] = new CallSite($node->getCall(), true);
			}
		}

		return $program;
	}

	// A chain a nullsafe operator may cut short before it reaches the call.
	private static function shortCircuits(Expr $expr): bool
	{
		while (
			$expr instanceof MethodCall
			|| $expr instanceof PropertyFetch
			|| $expr instanceof Expr\ArrayDimFetch
		) {
			$expr = $expr->var;
		}

		return $expr instanceof NullsafeMethodCall || $expr instanceof Expr\NullsafePropertyFetch;
	}

	/**
	 * @param array<mixed> $items
	 * @param list<Closure|ArrowFunction> $closures
	 * @return list<Node>
	 */
	private static function callsOfList(array $items, array &$closures): array
	{
		$program = [];
		foreach ($items as $item) {
			if ($item instanceof AstNode) {
				$program = array_merge($program, self::calls($item, $closures));
			}
		}

		return $program;
	}

	/**
	 * @param list<Node> $taken
	 * @param list<Node> $skipped
	 */
	private static function maybe(array $taken, array $skipped): Branch
	{
		return new Branch(Branch::KIND_EXPRESSION, [new Arm(null, $taken), new Arm(null, $skipped)]);
	}


	// The items a foreach over an array literal runs its body for, one after another (Loop::getUnrolled()): only where
	// the literal has a few plain items, the body leaves early nowhere (no break, continue, return, throw, goto or yield
	// of its own) and writes neither loop variable; null otherwise.

	/**
	 * @return array{string, string|null, list<array{Expr, Expr}>}|null
	 */
	private static function unrolled(Foreach_ $stmt): ?array
	{
		$literal = $stmt->expr;
		$value = $stmt->valueVar;
		$key = $stmt->keyVar;
		if (
			!$literal instanceof Array_
			|| count($literal->items) > self::UNROLLED_ITEMS
			|| $stmt->byRef
			|| !$value instanceof Variable
			|| !is_string($value->name)
			|| ($key !== null && (!$key instanceof Variable || !is_string($key->name)))
		) {
			return null;
		}

		$items = [];
		$next = 0;
		foreach ($literal->items as $item) {
			if ($item->unpack || $item->byRef) {
				return null;
			}

			if ($item->key === null) {
				$itemKey = new Int_($next);
				$next++;
			} elseif ($item->key instanceof Int_) {
				$itemKey = $item->key;
				$next = $item->key->value + 1;
			} elseif ($item->key instanceof String_) {
				$itemKey = $item->key;
			} else {
				return null;
			}

			$items[] = [$itemKey, $item->value];
		}

		$keyName = $key === null ? null : $key->name;
		$names = $keyName === null ? [$value->name] : [$value->name, $keyName];

		$leaves = BodyNodes::find(
			$stmt->stmts,
			static fn (AstNode $inner): bool => $inner instanceof Break_
				|| $inner instanceof Continue_
				|| $inner instanceof Return_
				|| $inner instanceof Throw_
				|| $inner instanceof Goto_
				|| $inner instanceof Yield_
				|| $inner instanceof YieldFrom
				|| self::writesAny($inner, $names),
			true,
		);

		return $leaves === [] ? [$value->name, $keyName, $items] : null;
	}

	/**
	 * @param list<string> $names
	 */
	private static function writesAny(AstNode $inner, array $names): bool
	{
		$target = null;
		if ($inner instanceof Assign || $inner instanceof AssignOp || $inner instanceof AssignRef) {
			$target = $inner->var;
		} elseif (
			$inner instanceof PreInc
			|| $inner instanceof PreDec
			|| $inner instanceof PostInc
			|| $inner instanceof PostDec
		) {
			$target = $inner->var;
		} elseif ($inner instanceof Foreach_) {
			return self::namesAny($inner->valueVar, $names) || ($inner->keyVar !== null && self::namesAny(
				$inner->keyVar,
				$names,
			));
		} elseif ($inner instanceof Unset_ || $inner instanceof Global_ || $inner instanceof Static_) {
			return true;
		} elseif ($inner instanceof Arg) {
			return $inner->byRef;
		} elseif ($inner instanceof FuncCall) {
			// A function may take the variable by reference.
			foreach ($inner->getRawArgs() as $arg) {
				if ($arg instanceof Arg && $arg->value instanceof Variable && self::namesAny($arg->value, $names)) {
					return true;
				}
			}
		}

		return $target !== null && self::namesAny($target, $names);
	}

	/**
	 * @param list<string> $names
	 */
	private static function namesAny(Expr $target, array $names): bool
	{
		foreach (BodyNodes::find(
			[$target],
			static fn (AstNode $inner): bool => $inner instanceof Variable,
		) as $variable) {
			if (
				!$variable instanceof Variable
				|| !is_string($variable->name)
				|| in_array($variable->name, $names, true)
			) {
				return true;
			}
		}

		return false;
	}

}
