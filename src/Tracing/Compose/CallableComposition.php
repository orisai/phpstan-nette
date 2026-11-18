<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Ir\CallableCreation;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use function assert;
use function count;
use function in_array;
use function is_string;
use function spl_object_id;
use function sprintf;
use function strtolower;

// Callable values: a closure, a first-class callable or a callable array is created without running anything; it runs
// where it is invoked (`$callback()`), handed to a call (as an arm the path may skip) or run by an event. A callable
// is named by where it is created (`ValueId::callable()`) and holds, as its fields, what it captures by value and the
// object it is bound to when that is not the traced object.
trait CallableComposition
{

	/** @var array<string, array{Expr, Frame}> */
	private array $callables = [];

	/** @var array<int, list<Expr>> */
	private array $createdByCall = [];

	/** @var array<string, CallLike> */
	private array $synthesized = [];

	/**
	 * @param list<Expr> $created
	 */
	private function created(array $created, Frame $frame, PathState $state): PathState
	{
		$activation = $frame->activation();
		foreach ($created as $expr) {
			$id = ValueId::callable($frame->getFile(), $expr->getStartFilePos());
			$this->callables[$id] = [$expr, $frame];
			if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
				foreach (self::captures($expr) as $name => $_) {
					$state = $state->withField($id, $name, $state->local($activation, $name));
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
		if ($call->isFirstClassCallable()) {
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

		$targets = [];
		foreach (Values::of($callee, $frame, $state, $this->hooks) as $id => $_) {
			$known = ValueId::isCallable($id) ? ($this->callables[$id] ?? null) : null;
			$target = $known === null ? null : $this->creationTarget($known[0], $known[1], $state, $id);
			if ($target !== null) {
				$targets[] = $target;
			}
		}

		return [$targets, false];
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
	// object's class runs as its own call would.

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

		if ($relative) {
			return $creation->isForeign() ? null : CallableTarget::own($method);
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
	// invocation of a value that may be another callable is also an opaque call handed its arguments.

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
		array $states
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
				$flow = $this->runTarget($target, $site, $args, $frame, [$state]);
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
		$attributes = $site->getAttributes();
		$kind = $target->getKind();
		$closure = $target->getClosure();
		$creation = $target->getCreation();
		$method = $target->getMethod();

		if ($closure !== null && $creation !== null) {
			$call = $this->synthesized[$key] ??= new FuncCall(new Variable("\0callable"), $args, $attributes);
			$flow = $this->runClosure($closure, $creation, $target->getId(), $call, $frame, $states);
		} elseif ($method !== null) {
			$call = $this->synthesized[$key] ??= new MethodCall(
				new Variable('this'),
				new Identifier($method->getName()),
				$args,
				$attributes,
			);
			assert($call instanceof MethodCall);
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
			$flow = $this->callSite(new CallSite($call), $frame, $states);
		}

		return $this->resultOf($flow, $call, $site, $frame);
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
	private function resultOf(Flow $flow, CallLike $synthesized, CallLike $site, Frame $frame): Flow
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
	 */
	private function runClosure(
		$closure,
		Frame $creation,
		?string $id,
		CallLike $call,
		Frame $frame,
		array $states
	): Flow
	{
		$key = 'closure:' . spl_object_id($closure);
		if (in_array($key, $this->stack, true)) {
			return Flow::of($states);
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
			$entering = $this->captured($closure, $closureFrame, $creation, $states);
		} else {
			foreach ($states as $state) {
				foreach (self::captures($closure) as $name => $byReference) {
					$ids = $state->field($id, $name);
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
		if ($call->isFirstClassCallable()) {
			return $states;
		}

		$reason = sprintf('in a callback %s passes to a call, which may not run it', $frame->label());
		foreach ($call->getArgs() as $arg) {
			$value = $arg->value;
			if ($arg->unpack || $value instanceof Closure || $value instanceof ArrowFunction) {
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
