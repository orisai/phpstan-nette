<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Ir\CallableCreation;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\TypeCombinator;
use function array_key_first;
use function array_slice;
use function assert;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function preg_match;
use function spl_object_id;
use function sprintf;
use function strpos;
use function strtolower;
use function substr;

// Callable values: a closure, a first-class callable or a callable array is created without running anything; it runs
// where it is invoked (`$callback()`), handed to a call (as an arm the path may skip) or run by an event. A callable
// is named by where it is created (`ValueId::callable()`) and holds, as its fields, what it captures by value and the
// object it is bound to when that is not the traced object.
/**
 * @internal
 */
trait CallableComposition
{

	/** @var array<string, array{Expr, Frame}> */
	private array $callables = [];

	/** @var array<int, list<Expr>> */
	private array $createdByCall = [];

	/** @var array<string, CallLike> */
	private array $synthesized = [];

	/** @var array<string, bool> */
	private array $assignedOnce = [];

	/** @var array<string, FuncCall> */
	private array $storeSites = [];

	/**
	 * @param list<Expr> $created
	 */
	private function created(array $created, Frame $frame, PathState $state): PathState
	{
		$activation = $frame->activation();
		foreach ($created as $expr) {
			$id = ValueId::callable($frame->getFile(), $expr->getStartFilePos());
			$this->callables[$id] = [$expr, $frame];
			if ($this->readsTarget($this->creationTarget($expr, $frame, $state, null), $frame)) {
				$state = $state->withField($id, Values::READABLE, [Values::READABLE => true]);
			}

			if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
				foreach (self::captures($expr) as $name => $byReference) {
					$state = $state->withField(
						$id,
						$byReference ? $name : Values::HELD . $name,
						$state->local($activation, $name),
					);
				}

				if (!$expr->static && $frame->isForeign()) {
					$state = $state->withField($id, self::BOUND, $state->local($activation, ValueId::THIS));
				}

				continue;
			}

			$receiver = $expr instanceof MethodCall
				? $expr->var
				: ($expr instanceof Array_ ? (CallableCreation::methodArray($expr)[0] ?? null) : null);
			if ($receiver === null || $receiver instanceof ClassConstFetch || self::isOwnReceiver($receiver, $frame)) {
				continue;
			}

			$state = $state->withField($id, self::BOUND, Values::of($receiver, $frame, $state, $this->hooks));
		}

		return $state;
	}

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function createdInArguments(CallLike $call, Frame $frame, array $states): array
	{
		if ($call->isPartialFunctionApplication()) {
			return $states;
		}

		$created = $this->createdByCall[spl_object_id($call)] ??= CallableCreation::in($call->getArgs());
		if ($created === []) {
			return $states;
		}

		$out = [];
		foreach ($states as $state) {
			$out[] = $this->created($created, $frame, $state);
		}

		return $out;
	}

	// The variables a closure captures, by value or by reference: its `use` variables, or every variable an arrow
	// function reads that is not its parameter.

	/**
	 * @param Closure|ArrowFunction $closure
	 * @return array<string, bool>
	 */
	private static function captures($closure): array
	{
		$captured = [];
		if ($closure instanceof Closure) {
			foreach ($closure->uses as $use) {
				if (is_string($use->var->name)) {
					$captured[$use->var->name] = $use->byRef;
				}
			}

			return $captured;
		}

		$parameters = [];
		foreach ($closure->params as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$parameters[$param->var->name] = true;
			}
		}

		foreach ((new NodeFinder())->findInstanceOf([$closure->expr], Variable::class) as $variable) {
			if (is_string($variable->name) && $variable->name !== 'this' && !isset($parameters[$variable->name])) {
				$captured[$variable->name] = false;
			}
		}

		return $captured;
	}

	private static function isOwnReceiver(Expr $receiver, Frame $frame): bool
	{
		return $receiver instanceof Variable
			&& $receiver->name === 'this'
			&& !$frame->isForeign()
			&& !$frame->isFree();
	}

	// What a callable value may be on the path, and whether those are all it may be. A callable written in place is
	// all it is; a value read from a local or a field may also be one the trace does not know.

	/**
	 * @return array{list<CallableTarget>, bool}
	 */
	private function callableTargets(Expr $callee, Frame $frame, PathState $state): array
	{
		if (CallableCreation::creates($callee)) {
			$target = $this->creationTarget($callee, $frame, $state, null);

			return $target === null ? [[], false] : [[$target], true];
		}

		if ($callee instanceof String_) {
			$target = $this->namedTarget($callee->value, $frame);

			return $target === null ? [[], false] : [[$target], true];
		}

		$ids = Values::of($callee, $frame, $state, $this->hooks);
		$targets = [];
		foreach ($ids as $id => $_) {
			if (ValueId::isAllocation($id)) {
				$class = $this->objectClass([$id => true]);
				if ($class !== null && $class->hasNativeMethod('__invoke')) {
					$targets[] = CallableTarget::object([$id => true], '__invoke', $class);
				}

				continue;
			}

			$known = ValueId::isCallable($id) ? ($this->callables[$id] ?? null) : null;
			$target = $known === null ? null : $this->creationTarget($known[0], $known[1], $state, $id);
			if ($target !== null) {
				$targets[] = $target;
			}
		}

		if ($callee instanceof New_ && $callee->class instanceof Name) {
			$class = $this->reflectionProvider->hasClass($callee->class->toString())
				? $this->reflectionProvider->getClass($callee->class->toString())
				: null;

			return $class !== null && $class->hasNativeMethod('__invoke')
				? [[CallableTarget::object($ids, '__invoke', $class)], true]
				: [[], false];
		}

		if ($targets === [] && $ids === []) {
			$class = $this->hooks->receiverClass($callee, $frame);
			if ($class !== null && $class->hasNativeMethod('__invoke')) {
				$targets[] = CallableTarget::object([], '__invoke', $class);
			}
		}

		$exact = $callee instanceof Variable
			&& is_string($callee->name)
			&& count($ids) === 1
			&& count($targets) === 1
			&& ValueId::isCallable(array_key_first($ids))
			&& $this->isAssignedOnce($frame, $callee->name);

		return [$targets, $exact];
	}

	// A function name or `Class::method` naming a callable.
	private function namedTarget(string $name, Frame $frame): ?CallableTarget
	{
		if (preg_match(
			'~^\\\\?[a-z_\\x80-\\xff][\\w\\x80-\\xff\\\\]*(::[a-z_\\x80-\\xff][\\w\\x80-\\xff]*)?$~i',
			$name,
		) !== 1) {
			return null;
		}

		$separator = strpos($name, '::');
		if ($separator !== false) {
			return $this->classMethodTarget(substr($name, 0, $separator), substr($name, $separator + 2), $frame);
		}

		$function = $this->resolveFunction(new FuncCall(new Name($name)));

		return $function === null ? null : CallableTarget::function($function->getName());
	}

	// A local holding a callable written once in the body, never written another way, aliased, passed on or reached
	// as any local: wherever it holds that callable, it holds only that one.
	private function isAssignedOnce(Frame $frame, string $name): bool
	{
		$node = $frame->getNode();
		$key = spl_object_id($node) . "\0" . $name;
		if (isset($this->assignedOnce[$key])) {
			return $this->assignedOnce[$key];
		}

		// A parameter or a variable a closure captures by value holds what the trace bound it to while the body writes it
		// no way.
		$bound = false;
		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				if ($param->byRef || $param->variadic) {
					return $this->assignedOnce[$key] = false;
				}

				$bound = true;
			}
		}

		if ($node instanceof Closure) {
			foreach ($node->uses as $use) {
				if ($use->var->name === $name) {
					if ($use->byRef) {
						return $this->assignedOnce[$key] = false;
					}

					$bound = true;
				}
			}
		}

		$writes = 0;
		$plain = true;
		foreach (BodyNodes::find(
			$node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []),
			static fn (Node $candidate): bool => true,
		) as $candidate) {
			if (
				$candidate instanceof Assign
				&& $candidate->var instanceof Variable
				&& $candidate->var->name === $name
			) {
				$writes++;
				$plain = $plain && CallableCreation::creates($candidate->expr);

				continue;
			}

			if (
				($candidate instanceof Variable && !is_string($candidate->name))
				|| $candidate instanceof Include_
				|| $candidate instanceof Eval_
				|| ($candidate instanceof FuncCall && $candidate->name instanceof Name && in_array(
					strtolower($candidate->name->toString()),
					['extract', 'parse_str', 'get_defined_vars', 'compact'],
					true,
				))
				|| self::writesOtherwise($candidate, $name)
			) {
				$plain = false;
			}
		}

		return $this->assignedOnce[$key] = $plain && $writes === ($bound ? 0 : 1);
	}

	private static function writesOtherwise(Node $node, string $name): bool
	{
		$named = static fn (?Node $target): bool => $target instanceof Variable && $target->name === $name;
		if ($node instanceof AssignRef) {
			return $named($node->var) || $named($node->expr);
		}

		if ($node instanceof AssignOp || $node instanceof PreInc || $node instanceof PostInc) {
			return $named($node->var);
		}

		if ($node instanceof Arg || $node instanceof ArrayItem) {
			return $named($node->value) && ($node instanceof Arg || $node->byRef);
		}

		if ($node instanceof List_) {
			foreach ($node->items as $item) {
				if ($item !== null && $named($item->value)) {
					return true;
				}
			}

			return false;
		}

		if ($node instanceof Foreach_) {
			return $named($node->keyVar) || $named($node->valueVar);
		}

		if ($node instanceof Catch_) {
			return $named($node->var);
		}

		if ($node instanceof Global_ || $node instanceof Unset_) {
			foreach ($node->vars as $var) {
				if ($named($var)) {
					return true;
				}
			}

			return false;
		}

		if ($node instanceof Static_) {
			foreach ($node->vars as $var) {
				if ($named($var->var)) {
					return true;
				}
			}

			return false;
		}

		if ($node instanceof Closure) {
			foreach ($node->uses as $use) {
				if ($use->byRef && $named($use->var)) {
					return true;
				}
			}
		}

		return false;
	}

	// A closure handed where its `$this` may be bound to another object (`Closure::bind()` to anything but `$this`, a
	// parameter PHPStan knows binds it, `@param-closure-this`) is not run as written: what it captured is out of sight.
	private function rebinds(CallLike $call, Arg $arg, int $position, Frame $frame, PathState $state): bool
	{
		if (
			$call instanceof StaticCall
			&& $call->class instanceof Name
			&& strtolower(ltrim($call->class->toString(), '\\')) === 'closure'
			&& $call->name instanceof Identifier
			&& $call->name->toLowerString() === 'bind'
		) {
			$bound = $call->getArgs()[1]->value ?? null;

			return $position === 0
				&& !($bound instanceof Variable && $bound->name === 'this' && !$frame->isForeign() && !$frame->isFree());
		}

		$parameters = $this->calleeParameters($call, $frame, $state);
		foreach ($parameters ?? [] as $index => $parameter) {
			if (
				($arg->name === null ? $index === $position : $parameter->getName() === $arg->name->toString())
				&& $parameter instanceof ExtendedParameterReflection
				&& $parameter->getClosureThisType() !== null
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function rebound(Expr $closure, Frame $frame, array $states): array
	{
		$out = [];
		foreach ($states as $state) {
			$ids = [];
			foreach (Values::of($closure, $frame, $state, $this->hooks) as $id => $_) {
				if (!ValueId::isCallable($id)) {
					continue;
				}

				foreach ($state->fields($id) as $name => $held) {
					if ($name !== Values::READABLE) {
						$ids += $held;
					}
				}
			}

			$out[] = $ids === [] ? $state : $this->hooks->escaped($ids, $frame, $state);
		}

		return $out;
	}

	/**
	 * @return list<ParameterReflection>|null
	 */
	private function calleeParameters(CallLike $call, Frame $frame, PathState $state): ?array
	{
		if ($call instanceof FuncCall) {
			$function = $this->resolveFunction($call);

			return $function === null ? null : $function->getVariants()[0]->getParameters();
		}

		if ($call instanceof New_) {
			$class = $call->class instanceof Name && $this->reflectionProvider->hasClass($call->class->toString())
				? $this->reflectionProvider->getClass($call->class->toString())
				: null;
			$name = '__construct';
		} elseif ($call instanceof StaticCall) {
			$class = $call->class instanceof Name ? $this->namedClass($call->class->toString(), $frame) : null;
			$name = $call->name instanceof Identifier ? $call->name->toString() : null;
		} elseif ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$class = $call->var instanceof Variable && $call->var->name === 'this' && !$frame->isFree()
				? $frame->getEntryClass()
				: $this->receiverClass($call->var, $frame, $state);
			$name = $call->name instanceof Identifier ? $call->name->toString() : null;
		} else {
			return null;
		}

		return $class !== null && $name !== null && $class->hasNativeMethod($name)
			? $class->getNativeMethod($name)->getVariants()[0]->getParameters()
			: null;
	}

	private function namedClass(string $name, Frame $frame): ?ClassReflection
	{
		$lower = strtolower($name);
		if ($lower === 'static' || $lower === 'self' || $lower === 'parent') {
			if ($frame->isFree()) {
				return null;
			}

			return $lower === 'static'
				? $frame->getEntryClass()
				: ($lower === 'self' ? $frame->getLexicalClass() : $frame->getLexicalClass()->getParentClass());
		}

		return $this->reflectionProvider->hasClass($name) ? $this->reflectionProvider->getClass($name) : null;
	}

	// call_user_func() and call_user_func_array() invoke the callable they are given, once, with the arguments given.

	/**
	 * @param list<PathState> $states
	 */
	private function userFunction(FunctionReflection $function, FuncCall $call, Frame $frame, array $states): ?Flow
	{
		$lower = strtolower($function->getName());
		$args = $call->getArgs();
		if (($lower !== 'call_user_func' && $lower !== 'call_user_func_array') || !isset($args[0])) {
			return null;
		}

		$passed = array_slice($args, 1);
		$unbound = [];
		if ($lower === 'call_user_func_array') {
			$array = $passed[0]->value ?? null;
			$passed = $array instanceof Array_ ? self::spread($array) : null;
			if ($passed === null) {
				$passed = [];
				if ($array !== null) {
					$unbound[] = $array;
				}
			}
		}

		$flow = $this->runCallableValue(
			$args[0]->value,
			$call,
			$passed,
			true,
			sprintf('in a callable %s calls, which may be another one', $frame->label()),
			$frame,
			$states,
		);
		if ($unbound === []) {
			return $flow;
		}

		$opaque = new OpaqueCall($call, OpaqueCall::UNBOUND, null, $unbound);
		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$out->add($bucket, $this->hooks->opaqueCall($opaque, $frame, $state), '');
			}
		}

		return $out;
	}

	// The arguments an array literal spreads into, null when its items cannot be read as arguments.

	/**
	 * @return list<Arg>|null
	 */
	private static function spread(Array_ $array): ?array
	{
		$args = [];
		foreach ($array->items as $item) {
			if ($item->byRef || $item->unpack) {
				return null;
			}

			if ($item->key === null) {
				$args[] = new Arg($item->value, false, false, $item->getAttributes());
			} elseif ($item->key instanceof String_) {
				$args[] = new Arg(
					$item->value,
					false,
					false,
					$item->getAttributes(),
					new Identifier($item->key->value),
				);
			} else {
				return null;
			}
		}

		return $args;
	}

	// A callable handed to code the trace does not read that it keeps to run later (PHPStan's later-invoked callable
	// parameters; a method's callable parameter by default) lets what the callable holds out of sight; one it invokes
	// before it returns runs as the arm at the call alone. A function or class method named by a string runs as an
	// arm at the call too.

	/**
	 * @param list<ParameterReflection> $parameters
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function keptCallables(array $parameters, bool $method, CallLike $call, Frame $frame, array $states): array
	{
		$reason = sprintf('in a callback %s passes to a call, which may not run it', $frame->label());
		$last = $parameters[count($parameters) - 1] ?? null;
		foreach ($call->getArgs() as $position => $arg) {
			$parameter = $parameters[$position] ?? ($last !== null && $last->isVariadic() ? $last : null);
			if ($arg->name !== null) {
				foreach ($parameters as $candidate) {
					$parameter = $candidate->getName() === $arg->name->toString() ? $candidate : $parameter;
				}
			}

			if ($parameter === null || !TypeCombinator::removeNull($parameter->getType())->isCallable()->yes()) {
				continue;
			}

			if ($arg->value instanceof String_) {
				$states = $this->runCallableValue($arg->value, $call, [], false, $reason, $frame, $states)->states(
					Flow::NEXT,
				);

				continue;
			}

			$invoked = $parameter instanceof ExtendedParameterReflection
				? $parameter->isImmediatelyInvokedCallable()
				: TrinaryLogic::createMaybe();
			if ($invoked->yes() || ($invoked->maybe() && !$method)) {
				continue;
			}

			$kept = [];
			foreach ($states as $state) {
				$ids = [];
				foreach (Values::of($arg->value, $frame, $state, $this->hooks) as $id => $_) {
					if (ValueId::isCallable($id)) {
						$ids += $this->releasedBy($id, $state);
					}
				}

				$kept[] = $ids === [] ? $state : $this->hooks->escaped($ids, $frame, $state);
			}

			$states = $kept;
		}

		return $states;
	}

	// What a callable kept by unread code lets out of sight: code holding a callable whose body the trace reads can only
	// invoke it, which the arm at the call runs, so only what it captures by reference may change later; one whose body
	// is not read lets everything it holds out.

	/**
	 * @return array<string, true>
	 */
	private function releasedBy(string $id, PathState $state): array
	{
		if ($state->field($id, Values::READABLE) === []) {
			return $state->fields($id) === [] ? [] : [$id => true];
		}

		$known = $this->callables[$id] ?? null;
		$closure = $known !== null && ($known[0] instanceof Closure || $known[0] instanceof ArrowFunction)
			? $known[0]
			: null;
		$released = [];
		foreach ($closure === null ? [] : self::captures($closure) as $name => $byReference) {
			if ($byReference) {
				$released += $state->field($id, $name);
			}
		}

		return $released;
	}

	// The body of what a callable runs is one the trace reads: a first-party closure without `goto`, a first-party
	// method or function with a body.
	private function readsTarget(?CallableTarget $target, Frame $creation): bool
	{
		if ($target === null) {
			return false;
		}

		$closure = $target->getClosure();
		if ($closure !== null) {
			return $this->readsBody($closure, $creation->getFile());
		}

		$method = $target->getMethod();
		if ($target->getKind() === CallableTarget::OBJECT) {
			$class = $target->getClass();
			$method = $class === null ? null : $this->calls->nativeMethodOn($class, $target->getName());
		} elseif (
			$target->getKind() === CallableTarget::STATIC
			&& $this->reflectionProvider->hasClass($target->getClassName())
		) {
			$method = $this->calls->nativeMethodOn(
				$this->reflectionProvider->getClass($target->getClassName()),
				$target->getName(),
			);
		}

		$file = $method === null ? false : $method->getFileName();
		if ($method !== null) {
			return !$method->isAbstract() && $file !== false && $this->boundary->isFirstParty($file);
		}

		if ($target->getKind() !== CallableTarget::FUNCTION) {
			return false;
		}

		$function = $this->resolveFunction(new FuncCall(new FullyQualified($target->getName())));
		$file = $function === null ? null : $function->getFileName();

		return $file !== null && $this->boundary->isFirstParty($file);
	}

	// A store into a property of the traced object, whose class runs what it keeps there (its events, its signals), or
	// of objects whose fields the trace keeps.

	/**
	 * @param list<PathState> $states
	 */
	private function followsStoresInto(Expr $holder, Frame $frame, array $states): bool
	{
		if ($holder instanceof Variable && $holder->name === 'this' && !$frame->isForeign() && !$frame->isFree()) {
			return true;
		}

		foreach ($states as $state) {
			$ids = Values::of($holder, $frame, $state, $this->hooks);
			if ($ids === [] || Values::allocations($ids) !== $ids) {
				return false;
			}
		}

		return true;
	}

	// A callable whose body the trace reads, stored where the trace does not follow it (a property of an object it
	// does not keep, a static or global, an element, a value returned to code it does not read), is kept like one
	// unread code holds: it may run at any later point, approximated by an arm where it is stored.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function storedCallables(Stmt $stmt, Leaf $leaf, Frame $frame, array $states): array
	{
		$stored = [];
		foreach ($leaf->getAssignments() as $assignment) {
			$target = $assignment->var;
			while ($target instanceof ArrayDimFetch) {
				$target = $target->var;
			}

			if (
				!$target instanceof Variable
				&& !$target instanceof List_
				&& !$target instanceof Array_
				&& !$assignment instanceof AssignOp
				&& !($target instanceof PropertyFetch && $this->followsStoresInto($target->var, $frame, $states))
			) {
				$stored[] = $assignment->expr;
			}
		}

		if ($stmt instanceof Return_ && $stmt->expr !== null && $frame->getCaller() === null) {
			$stored[] = $stmt->expr;
		}

		if ($stored === []) {
			return $states;
		}

		$reason = sprintf('in a callback %s stores, which may run later', $frame->label());
		$hidden = "\0stored:" . spl_object_id($stmt);
		$site = $this->storeSites[$hidden] ??= new FuncCall(new Variable($hidden), [], $stmt->getAttributes());
		$out = [];
		foreach ($states as $state) {
			$ids = [];
			foreach ($stored as $expr) {
				foreach ($this->held($expr, $frame, $state) as $id => $_) {
					if (ValueId::isCallable($id) && $state->field($id, Values::READABLE) !== []) {
						$ids[$id] = true;
					}
				}
			}

			if ($ids === []) {
				$out[] = $state;

				continue;
			}

			$flow = $this->runCallableValue(
				new Variable($hidden),
				$site,
				[],
				false,
				$reason,
				$frame,
				[$state->withLocal($frame->activation(), $hidden, $ids)],
			);
			foreach ($flow->states(Flow::NEXT) as $ran) {
				$out[] = $ran->withLocal($frame->activation(), $hidden, []);
			}
		}

		return $out;
	}

	// A callable value handed to code the trace does not read is handed as what it lets out of sight (`releasedBy()`):
	// the arm at the call runs a body the trace reads.

	/**
	 * @param list<Expr> $handed
	 * @return array{list<Expr>, PathState, list<string>}
	 */
	private function releasedHanded(array $handed, Frame $frame, PathState $state): array
	{
		$released = [];
		$hidden = [];
		foreach ($handed as $expr) {
			$ids = Values::of($expr, $frame, $state, $this->hooks);
			$callables = $ids !== [];
			foreach ($ids as $id => $_) {
				$callables = $callables && ValueId::isCallable($id) && isset($this->callables[$id]);
			}

			if (!$callables) {
				$released[] = $expr;

				continue;
			}

			$held = [];
			foreach ($ids as $id => $_) {
				$held += $this->releasedBy($id, $state);
			}

			$name = "\0released:" . spl_object_id($expr);
			$hidden[] = $name;
			$state = $state->withLocal($frame->activation(), $name, $held);
			$released[] = new Variable($name, $expr->getAttributes());
		}

		return [$released, $state, $hidden];
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private function readsBody($closure, string $file): bool
	{
		return $this->boundary->isFirstParty($file) && !$this->summaries->of($closure)->jumps();
	}

	// What a created callable runs: a closure, a method of the traced object (`own`), a method of another object, a
	// static method, or a function. Null when it names nothing the trace can resolve.

	private function creationTarget(Expr $created, Frame $creation, PathState $state, ?string $id): ?CallableTarget
	{
		if ($created instanceof Closure || $created instanceof ArrowFunction) {
			return CallableTarget::closure($created, $creation, $id);
		}

		if ($created instanceof FuncCall) {
			$function = $this->resolveFunction($created);

			return $function === null ? null : CallableTarget::function($function->getName());
		}

		if ($created instanceof StaticCall) {
			return $created->class instanceof Name && $created->name instanceof Identifier
				? $this->classMethodTarget($created->class->toString(), $created->name->toString(), $creation)
				: null;
		}

		if ($created instanceof MethodCall) {
			$receiver = $created->var;
			$name = $created->name instanceof Identifier ? $created->name->toString() : null;
		} elseif ($created instanceof Array_) {
			$named = CallableCreation::methodArray($created);
			if ($named === null) {
				return null;
			}

			[$receiver, $name] = $named;
			if ($receiver instanceof ClassConstFetch) {
				return $receiver->class instanceof Name
					? $this->classMethodTarget($receiver->class->toString(), $name, $creation)
					: null;
			}

			if (
				$receiver instanceof New_
				&& $receiver->class instanceof Name
				&& $this->reflectionProvider->hasClass($receiver->class->toString())
			) {
				// a method of an object created there
				return CallableTarget::object(
					Values::of($receiver, $creation, $state, $this->hooks),
					$name,
					$this->reflectionProvider->getClass($receiver->class->toString()),
				);
			}
		} else {
			return null;
		}

		if ($name === null) {
			return null;
		}

		if (self::isOwnReceiver($receiver, $creation)) {
			$ids = [ValueId::ENTRY => true];
		} else {
			$ids = $id === null
				? Values::of($receiver, $creation, $state, $this->hooks)
				: $state->field($id, self::BOUND);
		}

		if ($ids === [ValueId::ENTRY => true]) {
			$method = $this->calls->nativeMethodOn($this->entryClass, $name);

			return $method === null ? null : CallableTarget::own($method);
		}

		return CallableTarget::object(
			$ids,
			$name,
			$this->objectClass($ids) ?? $this->hooks->receiverClass($receiver, $creation),
		);
	}

	// A method named on a class, `self`, `static` or `parent` of the body creating the callable: one of the traced
	// object's class runs as its own call would, a static one of another object's class as itself.

	private function classMethodTarget(string $className, string $methodName, Frame $creation): ?CallableTarget
	{
		$lower = strtolower($className);
		$relative = in_array($lower, ['self', 'static', 'parent'], true);
		if ($relative && $creation->isFree()) {
			return null;
		}

		if ($lower === 'static') {
			$class = $creation->getEntryClass();
		} elseif ($lower === 'self') {
			$class = $creation->getLexicalClass();
		} elseif ($lower === 'parent') {
			$class = $creation->getLexicalClass()->getParentClass();
		} else {
			$class = $this->reflectionProvider->hasClass($className)
				? $this->reflectionProvider->getClass($className)
				: null;
		}

		$method = $class === null ? null : $this->calls->nativeMethodOn($class, $methodName);
		if ($class === null || $method === null) {
			return null;
		}

		if ($relative && !$creation->isForeign()) {
			return CallableTarget::own($method);
		}

		return $method->isStatic()
			? CallableTarget::staticMethod($method->getDeclaringClass()->getName(), $methodName)
			: null;
	}

	/**
	 * @param array<string, true> $ids
	 */
	private function objectClass(array $ids): ?ClassReflection
	{
		$allocated = null;
		foreach ($ids as $id => $_) {
			$class = ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null;
			if ($class === null || ($allocated !== null && $allocated !== $class)) {
				return null;
			}

			$allocated = $class;
		}

		return $allocated !== null && $this->reflectionProvider->hasClass($allocated)
			? $this->reflectionProvider->getClass($allocated)
			: null;
	}

	// A callable value invoked or run where a call hands it over. Invoked once (`$callback()`), a callable known to be
	// the only one the value may be runs certainly; otherwise each one it may be runs as an arm the path may skip, and an
	// invocation of a value that may be another callable is also an opaque call handed its arguments. An event's handlers
	// are handed the arguments the event's HandlerArguments gives each of them.

	/**
	 * @param array<Arg> $args
	 * @param list<PathState> $states
	 */
	private function runCallableValue(
		Expr $callee,
		CallLike $site,
		array $args,
		bool $invoked,
		string $reason,
		Frame $frame,
		array $states,
		?HandlerArguments $perHandler = null
	): Flow
	{
		$out = new Flow();
		foreach ($states as $state) {
			[$targets, $exhaustive] = $this->callableTargets($callee, $frame, $state);
			if ($invoked && $exhaustive && count($targets) === 1) {
				$out->absorb($this->runTarget($targets[0], $site, $args, $frame, [$state]), self::reasonFor($frame));

				continue;
			}

			$joined = Flow::of([$state]);
			foreach ($targets as $target) {
				$handed = $perHandler !== null && ($site instanceof MethodCall || $site instanceof NullsafeMethodCall)
					? $perHandler->of($target, $site, $frame) ?? $args
					: $args;
				$flow = $this->runTarget($target, $site, $handed, $frame, [$state]);
				foreach ($flow->buckets() as $bucket) {
					$joined->addAll(Flow::NEXT, $flow->states($bucket), $reason);
				}
			}

			$ran = $joined->states(Flow::NEXT);
			if (!$invoked || $exhaustive) {
				$out->addAll(Flow::NEXT, $ran, $reason);

				continue;
			}

			$handed = [];
			foreach ($args as $arg) {
				$handed[] = $arg->value;
			}

			foreach (Values::of($callee, $frame, $state, $this->hooks) as $id => $_) {
				if (!ValueId::isCallable($id) || !isset($this->callables[$id])) {
					$handed[] = $callee;

					break;
				}
			}

			$out->absorb($this->opaque($site, OpaqueCall::UNRESOLVED, null, $handed, $frame, $ran), $reason);
		}

		return $out;
	}

	/**
	 * @param array<Arg> $args
	 * @param list<PathState> $states
	 */
	private function runTarget(CallableTarget $target, CallLike $site, array $args, Frame $frame, array $states): Flow
	{
		$key = spl_object_id($site) . "\0" . $target->key();
		foreach ($args as $arg) {
			$key .= "\0" . spl_object_id($arg);
		}

		$attributes = $site->getAttributes();
		$kind = $target->getKind();
		$closure = $target->getClosure();
		$creation = $target->getCreation();
		$method = $target->getMethod();

		if ($closure !== null && $creation !== null) {
			$call = $this->synthesized[$key] ??= new FuncCall(new Variable("\0callable"), $args, $attributes);
			$this->iteratedAs($site, $call);
			$flow = $this->runClosure($closure, $creation, $target->getId(), $call, $frame, $states);
		} elseif ($method !== null) {
			$call = $this->synthesized[$key] ??= new MethodCall(
				new Variable('this'),
				new Identifier($method->getName()),
				$args,
				$attributes,
			);
			assert($call instanceof MethodCall);
			$this->iteratedAs($site, $call);
			$flow = $this->dispatch($method, $call, $frame, $states, $this->entryClass, false, $call->var);
			if (!$frame->isForeign() && !$frame->isFree()) {
				$flow = $this->overridden($method, $this->entryClass, $call, $frame, $states, $flow);
			}
		} elseif ($kind === CallableTarget::OBJECT) {
			$hidden = "\0callee:" . spl_object_id($site);
			$call = $this->synthesized[$key] ??= new MethodCall(
				new Variable($hidden),
				new Identifier($target->getName()),
				$args,
				$attributes,
			);
			assert($call instanceof MethodCall);
			$this->iteratedAs($site, $call);
			$receiving = [];
			foreach ($states as $state) {
				$receiving[] = $state->withLocal($frame->activation(), $hidden, $target->getReceiver());
			}

			$flow = $this->objectCall($call, $target->getClass(), $frame, $receiving);
		} else {
			$call = $this->synthesized[$key] ??= $kind === CallableTarget::STATIC
				? new StaticCall(
					new FullyQualified($target->getClassName()),
					new Identifier($target->getName()),
					$args,
					$attributes,
				)
				: new FuncCall(new FullyQualified($target->getName()), $args, $attributes);
			assert($call instanceof StaticCall || $call instanceof FuncCall);
			$flow = $this->callSite(new CallSite($call, isset($this->iterated[spl_object_id($site)])), $frame, $states);
		}

		return $this->resultOf($flow, $call, $site, $frame);
	}

	private function iteratedAs(CallLike $site, CallLike $call): void
	{
		if (isset($this->iterated[spl_object_id($site)])) {
			$this->iterated[spl_object_id($call)] = true;
		}
	}

	/**
	 * @param list<PathState> $states
	 */
	private function objectCall(MethodCall $call, ?ClassReflection $class, Frame $frame, array $states): Flow
	{
		[$handing, $passing] = $this->handing($call, $frame, $states);
		$out = Flow::of($passing);
		if ($handing !== []) {
			$out->absorb($this->foreignCall($call, $frame, $handing, $class), self::reasonFor($frame));
		}

		return $out;
	}

	// The value a synthesized call returns is the value of the call it stands for; the receiver it was handed through
	// is dropped.
	private function resultOf(Flow $flow, CallLike $synthesized, Expr $site, Frame $frame): Flow
	{
		if ($synthesized === $site) {
			return $flow;
		}

		$activation = $frame->activation();
		$hidden = "\0callee:" . spl_object_id($site);
		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$returned = $state->local($activation, ValueId::result($synthesized));
				if ($returned !== []) {
					$state = $state->withLocal(
						$activation,
						ValueId::result($site),
						$state->local($activation, ValueId::result($site)) + $returned,
					)->withLocal($activation, ValueId::result($synthesized), []);
				}

				$out->add($bucket, $state->withLocal($activation, $hidden, []), '');
			}
		}

		return $out;
	}

	// A closure value run by a call: what it captured by value where it was created (its fields; a literal at the
	// call reads the frame's locals), what it captures by reference as the creating frame holds it while that runs,
	// and its parameters bound to the call's arguments.

	/**
	 * @param Closure|ArrowFunction $closure
	 * @param list<PathState> $states
	 * @param array<string, array<string, true>> $held
	 */
	private function runClosure(
		$closure,
		Frame $creation,
		?string $id,
		CallLike $call,
		Frame $frame,
		array $states,
		array $held = []
	): Flow
	{
		$key = 'closure:' . spl_object_id($closure);
		if (in_array($key, $this->stack, true)) {
			return Flow::of($states);
		}

		if ($this->deferred($closure, $call)) {
			$held = [];
			foreach ($states as $state) {
				$ids = [];
				foreach (self::captures($closure) as $name => $byReference) {
					$ids += $id === null
						? $state->local($creation->activation(), $name)
						: $state->field($id, $byReference ? $name : Values::HELD . $name);
				}

				$held[] = $ids === [] ? $state : $this->hooks->escaped($ids, $frame, $state);
			}

			return Flow::of($held);
		}

		$closureFrame = new Frame(
			$creation->getEntryClass(),
			$creation->getLexicalClass(),
			'{closure}',
			$creation->getFile(),
			$key,
			$closure,
			$frame,
			$call,
			null,
			$creation->isForeign(),
		);
		$activation = $closureFrame->activation();
		$outer = $creation->activation();
		$live = isset($this->live[$outer]);
		$entering = [];
		if ($id === null) {
			$entering = $this->captured($closure, $closureFrame, $creation, $states, $held);
		} else {
			foreach ($states as $state) {
				foreach (self::captures($closure) as $name => $byReference) {
					$ids = $state->field($id, $byReference ? $name : Values::HELD . $name);
					if ($byReference && $live) {
						$ids += $state->local($outer, $name);
					}

					$state = $state->withLocal($activation, $name, $ids);
				}

				if ($creation->isForeign()) {
					$state = $state->withLocal($activation, ValueId::THIS, $state->field($id, self::BOUND));
				}

				$entering[] = $state;
			}
		}

		if ($this->summaries->of($closure)->jumps() || !$this->withinEntries()) {
			return Flow::of($this->unreadClosure($closureFrame, $entering));
		}

		$flow = $this->body(
			$closureFrame,
			$key,
			!$this->boundary->isFirstParty($creation->getFile()),
			$this->bound($closureFrame, $frame, null, $entering),
		);
		if ($live) {
			$flow = self::capturedBack($closure, $closureFrame, $creation, $flow);
		}

		$out = self::returning($this->leaving($flow, $closureFrame, $frame, $call), self::reasonFor($closureFrame));

		return $this->unbound($out, $call, $closure, $frame);
	}

	// The callables a call is handed as arguments may run there, later or never: each runs as an arm the path may skip.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function callableArms(CallLike $call, Frame $frame, array $states): array
	{
		if ($call->isPartialFunctionApplication()) {
			return $states;
		}

		$reason = sprintf('in a callback %s passes to a call, which may not run it', $frame->label());
		foreach ($call->getArgs() as $position => $arg) {
			$value = $arg->value;
			if ($arg->unpack || $value instanceof Closure || $value instanceof ArrowFunction) {
				continue;
			}

			if ($states !== [] && $this->rebinds($call, $arg, (int) $position, $frame, $states[0])) {
				$states = $this->rebound($value, $frame, $states);

				continue;
			}

			$callable = CallableCreation::creates($value);
			if (!$callable) {
				foreach ($states as $state) {
					foreach (Values::of($value, $frame, $state, $this->hooks) as $id => $_) {
						$callable = $callable || ValueId::isCallable($id);
					}
				}
			}

			if ($callable) {
				$states = $this->runCallableValue($value, $call, [], false, $reason, $frame, $states)
					->states(Flow::NEXT);
			}
		}

		return $states;
	}

}
