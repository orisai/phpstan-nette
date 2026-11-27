<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\TraceHooks;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Compose\Values;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Traced;
use function array_keys;
use function array_unique;
use function array_values;
use function assert;
use function implode;
use function sort;
use function strrpos;
use function strtolower;
use function substr;

// A domain tracing `new Traced()` objects: `mark('name', $value)` records the mark with the objects the value may be,
// a call handed a traced value (as its receiver or an argument) is followed, and what an unread call is handed or what
// leaves the trace's sight is recorded as a mark too.
final class TracedValueHooks implements TraceHooks
{

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		if (!$stmt instanceof Expression) {
			return $state;
		}

		$expr = $stmt->expr instanceof Coalesce ? $stmt->expr->left : $stmt->expr;
		if (
			!$expr instanceof FuncCall
			|| !$expr->name instanceof Name
			|| $expr->name->toString() !== 'mark'
			|| !($expr->args[0] ?? null) instanceof Arg
			|| !$expr->args[0]->value instanceof String_
		) {
			return $state;
		}

		$mark = $expr->args[0]->value->value;
		$held = $expr->args[1] ?? null;
		if ($held instanceof Arg) {
			$mark .= ':' . self::described(Values::of($held->value, $frame, $state, $this));
		}

		return self::marked($state, $mark);
	}

	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return false;
	}

	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		return $expr instanceof New_ && $expr->class instanceof Name && $expr->class->toString() === Traced::class
			? ['T' => true]
			: [];
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		return [];
	}

	public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
	{
		if (
			($call instanceof MethodCall || $call instanceof NullsafeMethodCall)
			&& Values::reachable(Values::of($call->var, $frame, $state, $this), $state) !== []
		) {
			return true;
		}

		if (
			$call->isFirstClassCallable()
			|| ($call instanceof FuncCall && $call->name instanceof Name && $call->name->toString() === 'mark')
		) {
			return false;
		}

		foreach ($call->getArgs() as $arg) {
			if (Values::reachable(Values::of($arg->value, $frame, $state, $this), $state) !== []) {
				return true;
			}
		}

		return false;
	}

	public function escaped(array $ids, Frame $frame, PathState $state): PathState
	{
		return self::marked($state, 'escaped:' . self::described(Values::reachable($ids, $state)));
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return self::marked($state, 'exposed:' . self::described(Values::reachable($ids, $state)));
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		return [];
	}

	public function holdsFields(string $id): bool
	{
		return false;
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		$ids = [];
		foreach ($call->getHanded() as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		return self::marked(
			$state,
			'opaque:' . $call->getReason() . ':' . ($call->getCallee() ?? '?') . ':'
				. self::described(Values::reachable($ids, $state)),
		);
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		return null;
	}

	public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
	{
		return null;
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		return null;
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		return null;
	}

	public function mayTerminate(string $methodName): bool
	{
		return false;
	}

	public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		return $condition instanceof ConstFetch ? strtolower($condition->name->toString()) === 'true' : null;
	}

	public function allocation(
		New_ $call,
		ClassReflection $class,
		string $id,
		Frame $frame,
		PathState $state
	): ?PathState
	{
		return null;
	}

	public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
	{
		return null;
	}

	public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

	public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function described(array $ids): string
	{
		$names = [];
		foreach (array_keys($ids) as $id) {
			if (ValueId::isAllocation($id)) {
				$names[] = 'new:' . substr(
					ValueId::allocatedClass($id),
					(int) strrpos(ValueId::allocatedClass($id), '\\') + 1,
				);
			} elseif (ValueId::isCallable($id)) {
				$names[] = 'fn';
			} else {
				$names[] = $id;
			}
		}

		$names = array_values(array_unique($names));
		sort($names);

		return implode(',', $names);
	}

	private static function marked(PathState $state, string $mark): PathState
	{
		$domain = $state->getDomain();
		assert($domain instanceof MarkState);

		return $state->withDomain($domain->with($mark));
	}

	/**
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

}
