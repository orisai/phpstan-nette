<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Includes\IncludeAnswer;
use OriPhpstan\Nette\Tracing\Includes\IncludeReach;
use OriPhpstan\Nette\Tracing\Ir\Branch;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Jump;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Ir\Loop;
use OriPhpstan\Nette\Tracing\Ir\MagicCall;
use OriPhpstan\Nette\Tracing\Ir\Node;
use OriPhpstan\Nette\Tracing\Ir\PropertyAccess;
use OriPhpstan\Nette\Tracing\Ir\TryNode;
use OriPhpstan\Nette\Tracing\Model\ModelVocabulary;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\Summary\MethodSummary;
use OriPhpstan\Nette\Tracing\Summary\ScopeAccess;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node as AstNode;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\NeverType;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use stdClass;
use function array_key_exists;
use function array_pop;
use function array_slice;
use function assert;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function max;
use function spl_object_id;
use function sprintf;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;

// Runs summarised programs for one class over a set of paths. A call on $this, self, static or parent enters the
// first-party method it resolves to; a call outside the first-party paths is answered by a tested model when one
// claims it, and otherwise followed into its body - for a call on another object only when it is handed a traced
// value. A call whose body is not read is the hooks' opaque call. Paths forking on the path variables stay
// apart; the rest joins at the end of every branch, loop and try.
final class Composer
{

	use CallableComposition;

	private const MAX_DEPTH = 64;

	// Vendor bodies nested in one another, and vendor bodies entered in one trace: past either, a call is opaque.
	public const MAX_VENDOR_DEPTH = 8;

	public const MAX_VENDOR_ENTRIES = 512;

	// The bodies one trace enters, closures included: past it the trace is spent, every further call is opaque and the
	// hooks hear why (BudgetListener), so no runaway grows until the process dies.
	public const MAX_BODY_ENTRIES = 4_096;

	private const REFLECTION_WRITES = [
		'setvalue',
		'setstaticpropertyvalue',
		'setrawvalue',
		'invoke',
		'invokeargs',
		'newinstance',
		'newinstanceargs',
		'newlazyghost',
		'newlazyproxy',
		'getclosure',
	];

	// PHPStan's functions for its own tests and dumpTrace(), which run nothing, found or not.
	private const ANALYSIS_ONLY_FUNCTIONS = [
		'phpstan\\dumptype',
		'phpstan\\dumpnativetype',
		'phpstan\\dumpphpdoctype',
		'phpstan\\testing\\asserttype',
		'phpstan\\testing\\assertnativetype',
		'phpstan\\testing\\assertsupertype',
		'phpstan\\testing\\assertvariablecertainty',
		'oriphpstan\\nette\\tracing\\testing\\dumptrace',
	];

	private const BREAK_PREFIX = 'break:';

	private const CONTINUE_PREFIX = 'continue:';

	private const BOUND = Values::HELD . 'bound';

	// The class a path leaving by a throw throws, when it is known.
	private const THROWN = "\0thrown";

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private TraceHooks $hooks;

	private ClassReflection $entryClass;

	/** @var list<string> */
	private array $stack = [];

	/** @var list<bool> */
	private array $vendorStack = [];

	private int $vendorEntries = 0;

	private int $bodiesEntered = 0;

	private int $bodyEntries = 0;

	private ?string $spent = null;

	/** @var array<string, true> */
	private array $entered = [];

	/** @var array<string, true> */
	private array $called = [];

	/** @var array<string, true> */
	private array $readFiles = [];

	/** @var array<string, bool> */
	private array $never = [];

	/** @var array<string, int> */
	private array $live = [];

	/** @var array<string, MethodCall|New_> */
	private array $callbacks = [];

	/** @var array<int, true> */
	private array $callbackCalls = [];

	/** @var array<string, bool> */
	private array $neverReturning = [];

	/** @var array<string, array<string, array<string, true>>> */
	private array $environments = [];

	/** @var list<array{string, list<PathState>}> */
	private array $tries = [];

	/** @var array<string, MethodCall> */
	private array $hookCalls = [];

	/** @var array<int, true> */
	private array $iterated = [];

	/** @var array<int, int> */
	private array $scopeAccess = [];

	/** @var array<int, IncludeReach> */
	private array $includeReaches = [];

	/** @var array<string, MagicCall> */
	private array $magicAccesses = [];

	/** @var array<string, ReflectionMethod|null> */
	private array $hookMethods = [];

	private ?PathObserver $observer = null;

	private ?TraceRecorder $recorder = null;

	private ?HandlerArguments $handlerArguments = null;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		CallResolver $calls,
		VendorBoundary $boundary,
		TraceHooks $hooks,
		ClassReflection $entryClass
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->calls = $calls;
		$this->boundary = $boundary;
		$this->hooks = $hooks;
		$this->entryClass = $entryClass;
	}

	public function observe(?PathObserver $observer): void
	{
		$this->observer = $observer;
	}

	public function record(?TraceRecorder $recorder): void
	{
		$this->recorder = $recorder;
	}

	public function handArguments(?HandlerArguments $arguments): void
	{
		$this->handlerArguments = $arguments;
	}

	public function getEntryClass(): ClassReflection
	{
		return $this->entryClass;
	}

	// How many paths entered a body, each call and each path counted: a measure of the trace's work that does not depend
	// on the machine.
	public function getBodiesEntered(): int
	{
		return $this->bodiesEntered;
	}

	// The bodies of the traced object entered so far, by declaring class and lower-cased method name.

	/**
	 * @return array<string, true>
	 */
	public function getEntered(): array
	{
		return $this->entered;
	}

	// The bodies entered so far through a call of another body, by the same key.

	/**
	 * @return array<string, true>
	 */
	public function getCalled(): array
	{
		return $this->called;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		$files = [];
		foreach ($this->readFiles as $file => $_) {
			$files[] = $file;
		}

		return $files;
	}

	public static function methodKey(string $declaringClass, string $methodName): string
	{
		return $declaringClass . '::' . strtolower($methodName);
	}

	public static function functionKey(string $functionName): string
	{
		return 'function ' . strtolower($functionName);
	}

	// The class a function or a script's top level is composed for: one without members, so no call on $this,
	// self, static or parent resolves.
	public static function freeClass(ReflectionProvider $reflectionProvider): ClassReflection
	{
		return $reflectionProvider->getClass(stdClass::class);
	}

	// A first-party function entered from outside, without a call binding its parameters.

	/**
	 * @param list<PathState> $states
	 */
	public function invokeFunction(string $name, string $file, Function_ $node, array $states): Flow
	{
		$refusal = null;

		return $this->enterFunction($name, $file, $node, $states, null, null, $refusal) ?? Flow::of($states);
	}

	// The top-level statements of a script, named by the label.

	/**
	 * @param list<PathState> $states
	 */
	public function invokeScript(Function_ $node, string $file, string $label, array $states): Flow
	{
		$free = self::freeClass($this->reflectionProvider);
		$key = $file . ':' . $node->name->toString();
		$this->readFiles[$file] = true;
		if ($this->summaries->of($node)->jumps()) {
			return Flow::of($states);
		}

		$frame = new Frame($free, $free, $node->name->toString(), $file, $key, $node, null, null, $label);
		$flow = $this->leaving($this->body($frame, $key, false, $states), $frame, null, null);

		return self::returning($flow, self::reasonFor($frame));
	}

	// The method of that name the entry class resolves, entered as a call on $this would be.

	/**
	 * @param list<PathState> $states
	 */
	public function invokeNamed(string $methodName, array $states): Flow
	{
		$native = $this->entryClass->getNativeReflection();
		if (!$native->hasMethod($methodName)) {
			return Flow::of($states);
		}

		return $this->invoke($native->getMethod($methodName), $states);
	}

	// A first-party method of the traced object run by the driver of the trace with arguments: each expression is what the
	// parameter at its position holds, evaluated in the entry frame, whose $this is the traced object. A method that is not
	// first-party is run as invoke() runs it.

	/**
	 * @param list<Expr> $arguments
	 * @param list<PathState> $states
	 */
	public function invokeWith(ReflectionMethod $target, array $arguments, array $states): Flow
	{
		$file = $target->getFileName();
		if ($file === false || !$this->boundary->isFirstParty($file)) {
			return $this->invoke($target, $states);
		}

		$args = [];
		foreach ($arguments as $argument) {
			$args[] = new Arg($argument);
		}

		$caller = new Frame($this->entryClass, $this->entryClass, 'entry', '', 'entry', new ClassMethod('entry'));
		$call = new MethodCall(new Variable('this'), new Identifier($target->getName()), $args);
		$refusal = null;

		return $this->enter($target, $file, $states, $caller, $call, $this->entryClass, false, null, $refusal)
			?? $this->invoke($target, $states);
	}

	// A first-party method run by the driver of the trace with its parameters bound to objects, by position, as a
	// closure's are (invokeClosure()); null where its body is not read.

	/**
	 * @param array<int, array<string, true>> $parameters
	 * @param list<PathState> $states
	 */
	public function invokeBound(ReflectionMethod $target, array $parameters, array $states): ?Flow
	{
		$file = $target->getFileName();
		if ($file === false || !$this->boundary->isFirstParty($file)) {
			return null;
		}

		$refusal = null;

		return $this->enter(
			$target,
			$file,
			$states,
			null,
			null,
			$this->entryClass,
			false,
			null,
			$refusal,
			$parameters,
		);
	}

	// A method of the traced object run by the driver of the trace: entered when first-party, answered by a model, followed
	// outside the first-party paths, and opaque - handed the traced object - when it cannot be read.

	/**
	 * @param list<PathState> $states
	 */
	public function invoke(ReflectionMethod $target, array $states): Flow
	{
		$file = $target->getFileName();
		$firstParty = $file !== false && $this->boundary->isFirstParty($file);
		if (!$firstParty) {
			$frame = new Frame(
				$this->entryClass,
				$this->entryClass,
				$target->getName(),
				'',
				'entry',
				new ClassMethod($target->getName()),
			);
			if ($this->hooks->models($target, $this->entryClass, $frame)) {
				return $this->runOn($target, $states);
			}
		}

		$refusal = null;
		$flow = $file === false || (!$firstParty && !$this->boundary->isReadable($file))
			? null
			: $this->enter($target, $file, $states, null, null, $this->entryClass, false, null, $refusal);
		if ($flow !== null) {
			return $flow;
		}

		$call = new MethodCall(new Variable('this'), new Identifier($target->getName()));
		$frame = new Frame(
			$this->entryClass,
			$this->entryClass,
			$target->getName(),
			$file === false ? '' : $file,
			'entry',
			new ClassMethod($target->getName()),
		);

		return $this->opaque(
			$call,
			$refusal ?? OpaqueCall::UNREADABLE,
			self::methodLabel($target),
			[$call->var],
			$frame,
			$states,
		);
	}

	// A closure composed where it is written, its captured variables read in the enclosing frame, or one wired
	// elsewhere, composed for the traced class.

	// A closure the driver runs itself may have its parameters bound to objects, by position.

	/**
	 * @param Closure|ArrowFunction $closure
	 * @param list<PathState> $states
	 * @param array<int, array<string, true>> $parameters
	 */
	public function invokeClosure(
		$closure,
		ClassReflection $lexicalClass,
		string $file,
		array $states,
		?Frame $enclosing = null,
		array $parameters = []
	): Flow
	{
		$key = 'closure:' . spl_object_id($closure);
		if (in_array($key, $this->stack, true)) {
			return Flow::of($states);
		}

		$frame = new Frame(
			$enclosing === null ? $this->entryClass : $enclosing->getEntryClass(),
			$lexicalClass,
			'{closure}',
			$file,
			$key,
			$closure,
			null,
			null,
			null,
			$enclosing !== null && $enclosing->isForeign(),
			$enclosing,
		);
		$states = $enclosing === null ? $states : $this->captured($closure, $frame, $enclosing, $states);
		foreach ($parameters as $position => $ids) {
			$param = $closure->params[$position] ?? null;
			if ($param === null || !$param->var instanceof Variable || !is_string($param->var->name)) {
				continue;
			}

			foreach ($states as $index => $state) {
				$states[$index] = $state->withLocal($frame->activation(), $param->var->name, $ids);
			}
		}

		if ($this->summaries->of($closure)->jumps()) {
			return Flow::of($this->unreadClosure($frame, $states));
		}

		$flow = $this->body($frame, $key, !$this->boundary->isFirstParty($frame->getStandingFile()), $states);
		if ($enclosing !== null) {
			$flow = self::capturedBack($closure, $frame, $enclosing, $flow);
		}

		return self::returning($this->leaving($flow, $frame, null, null), self::reasonFor($frame));
	}

	private static function methodLabel(ReflectionMethod $target): string
	{
		return $target->getDeclaringClass()->getName() . '::' . $target->getName() . '()';
	}

	/**
	 * @param list<Node> $program
	 * @param list<PathState> $states
	 */
	public function program(array $program, Frame $frame, array $states): Flow
	{
		$reason = self::reasonFor($frame);
		$out = new Flow();
		$entered = $states !== [];
		foreach ($program as $index => $node) {
			if ($states === []) {
				if ($entered) {
					$out = $this->unreachableTail(array_slice($program, $index), $frame, $out);
				}

				break;
			}

			if ($node instanceof Leaf) {
				$next = [];
				$stmt = $node->getStmt();
				$created = $node->getCreated();
				$access = $this->scopeAccess[spl_object_id($stmt)] ??= ScopeAccess::of($stmt);
				foreach ($states as $state) {
					if ($created !== []) {
						$state = $this->created($created, $frame, $state);
					}

					if ($access !== 0) {
						$state = $this->exposedScope($stmt, $access, $frame, $state);
					}

					if ($this->observer !== null) {
						$this->observer->reached($stmt, $frame, $state);
					}

					$assigned = Values::assigned(
						$node,
						$frame,
						$this->hooks->leaf($stmt, $frame, $state),
						$this->hooks,
					);
					foreach ($this->storedCallables($stmt, $node, $frame, [$assigned]) as $ran) {
						$next[] = $ran;
					}
				}

				$states = $next;
				$this->collected($frame, $states);

				continue;
			}

			if ($node instanceof Jump) {
				if ($node->getKind() === Jump::THROW) {
					$thrown = [];
					foreach ($states as $state) {
						$thrown[] = $node->getThrown() === null
							? $state->withoutVar(self::THROWN)
							: $state->withVar(self::THROWN, $node->getThrown());
					}

					$states = $thrown;
				}

				$out->addAll(self::jumpBucket($node), $states, $reason);
				$states = [];

				continue;
			}

			if ($node instanceof CallSite) {
				$flow = $this->callSite($node, $frame, $states);
			} elseif ($node instanceof Branch) {
				$flow = $this->branch($node, $frame, $states);
			} elseif ($node instanceof Loop) {
				$flow = $this->loop($node, $frame, $states);
			} elseif ($node instanceof TryNode) {
				$flow = $this->tryNode($node, $frame, $states);
			} elseif ($node instanceof PropertyAccess) {
				$flow = $this->propertyAccess($node, $frame, $states);
			} elseif ($node instanceof MagicCall) {
				$flow = $this->magicCall($node, $frame, $states);
			} else {
				continue;
			}

			$out->absorbExits($flow, $reason);
			$states = $flow->states(Flow::NEXT);
			$this->collected($frame, $states);
		}

		$out->addAll(Flow::NEXT, $states, $reason);

		return $out;
	}

	/**
	 * @param list<Node> $tail
	 */
	private function unreachableTail(array $tail, Frame $frame, Flow $out): Flow
	{
		$stmts = [];
		foreach (MethodSummary::leavesOf($tail) as [$stmt]) {
			$stmts[] = $stmt;
		}

		if ($stmts === []) {
			return $out;
		}

		return $out->mapped(fn (PathState $state): PathState => $this->hooks->unreachable($stmts, $frame, $state));
	}

	/**
	 * @param list<PathState> $states
	 */
	private function callSite(CallSite $node, Frame $frame, array $states): Flow
	{
		$call = $node->getCall();
		if ($node->isIterated()) {
			$this->iterated[spl_object_id($call)] = true;
		}

		$states = $this->callableArms($call, $frame, $this->closureArms(
			$call,
			$frame,
			$this->createdInArguments($call, $frame, $states),
		));
		if ($states === []) {
			return new Flow();
		}

		$reached = [];
		foreach ($states as $state) {
			$reached[] = $state = $this->hooks->beforeCall($call, $frame, $state);
			if ($this->observer !== null) {
				$this->observer->reached($call, $frame, $state);
			}
		}

		$states = $reached;

		if ($call instanceof FuncCall) {
			return $this->functionCall($call, $frame, $states);
		}

		if ($call instanceof New_) {
			return $this->construction($call, $frame, $states);
		}

		$parentHook = $call instanceof StaticCall ? $this->parentHook($call, $frame) : null;
		if ($parentHook !== null) {
			return $this->dispatch(
				$parentHook,
				$call,
				$frame,
				$states,
				$frame->getEntryClass(),
				$frame->isForeign(),
				new Variable('this'),
			);
		}

		$own = $this->calls->resolve($call, $frame->getEntryClass(), $frame->getLexicalClass());
		if ($own !== null) {
			$flow = $this->dispatch(
				$own,
				$call,
				$frame,
				$states,
				$frame->getEntryClass(),
				$frame->isForeign(),
				$call instanceof StaticCall ? new Variable('this') : $call->var,
			);

			return self::isLateBound($call, $frame)
				? $this->overridden($own, $frame->getEntryClass(), $call, $frame, $states, $flow)
				: $flow;
		}

		$onThis = !$call instanceof StaticCall
			&& $call->var instanceof Variable
			&& $call->var->name === 'this'
			&& !$frame->isFree();
		if ($onThis) {
			$event = $this->event($call, $frame->getEntryClass(), $frame, $states);
			if ($event !== null) {
				return $event;
			}
		}

		[$handing, $passing] = $this->handing($call, $frame, $states);
		$out = Flow::of($passing);
		if ($passing !== [] && $this->neverReturns($call, $frame)) {
			$out = self::ended($out);
		}

		$groups = [];
		foreach ($handing as $state) {
			$receiver = $this->foreignReceiver($call, $frame, $state);
			$group = $receiver === null ? '' : $receiver->getName();
			$groups[$group][0] = $receiver;
			$groups[$group][1][] = $state;
		}

		foreach ($groups as [$receiver, $group]) {
			$out->absorb($this->foreignCall($call, $frame, $group, $receiver), self::reasonFor($frame));
		}

		return $out;
	}

	// A call on the traced object of its own class (`$this->`, `static::`), whose runtime class may be a subclass.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private static function isLateBound($call, Frame $frame): bool
	{
		if ($frame->isForeign() || $frame->isFree()) {
			return false;
		}

		if ($call instanceof StaticCall) {
			return $call->class instanceof Name && strtolower($call->class->toString()) === 'static';
		}

		return $call->var instanceof Variable && $call->var->name === 'this';
	}

	// The paths of a call that may run an override the trace does not read: those running the body it read, and those
	// handing what the call is handed to the override.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param list<PathState> $states
	 */
	private function overridden(
		ReflectionMethod $target,
		ClassReflection $receiver,
		$call,
		Frame $frame,
		array $states,
		Flow $flow
	): Flow
	{
		if (!$this->hooks->mayOverride($target, $receiver, $frame)) {
			return $flow;
		}

		$flow->absorb(
			$this->opaque(
				$call,
				OpaqueCall::OVERRIDABLE,
				self::methodLabel($target),
				self::handedBy($call, $frame),
				$frame,
				$states,
			),
			self::reasonFor($frame),
		);

		return $flow;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param list<PathState> $states
	 */
	private function foreignCall($call, Frame $frame, array $states, ?ClassReflection $receiver): Flow
	{
		$target = $receiver === null || !$call->name instanceof Identifier
			? null
			: $this->calls->nativeMethodOn($receiver, $call->name->toString());
		if ($receiver !== null && $target === null && !$call instanceof StaticCall) {
			$event = $this->event($call, $receiver, $frame, $states);
			if ($event !== null) {
				return $event;
			}

			[$modelled, $unmodelled] = $this->undeclared($call, $receiver, $frame, $states);
			if ($unmodelled === []) {
				return $modelled;
			}

			if (count($unmodelled) !== count($states)) {
				$modelled->absorb(
					$this->opaque(
						$call,
						OpaqueCall::UNRESOLVED,
						null,
						self::handedBy($call, $frame),
						$frame,
						$unmodelled,
					),
					'',
				);

				return $modelled;
			}
		}

		if ($receiver === null || $target === null) {
			return $this->opaque($call, OpaqueCall::UNRESOLVED, null, self::handedBy($call, $frame), $frame, $states);
		}

		$flow = $this->dispatch(
			$target,
			$call,
			$frame,
			$states,
			$receiver,
			true,
			$call instanceof StaticCall ? null : $call->var,
		);

		return !$call instanceof StaticCall && $this->typedByHooks($call->var, $frame, $states[0])
			? $this->overridden($target, $receiver, $call, $frame, $states, $flow)
			: $flow;
	}

	// A call of a method the receiver's class does not declare (a magic or an extension method) the hooks model on some
	// paths, and the paths they do not.

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 * @param list<PathState> $states
	 * @return array{Flow, list<PathState>}
	 */
	private function undeclared($call, ClassReflection $receiver, Frame $frame, array $states): array
	{
		$flow = new Flow();
		$unmodelled = [];
		foreach ($states as $state) {
			$effect = $this->hooks->undeclaredCall($receiver, $call, $frame, $state);
			if ($effect === null) {
				$unmodelled[] = $state;

				continue;
			}

			$flow->add($effect[0], $effect[1], '');
			if (isset($effect[2])) {
				$flow->add(Flow::NEXT, $effect[2], '');
			}
		}

		return [$flow, $unmodelled];
	}

	// A receiver the domain typed, rather than the traced object or an allocation of a known class.
	private function typedByHooks(Expr $receiver, Frame $frame, PathState $state): bool
	{
		$ids = Values::of($receiver, $frame, $state, $this->hooks);
		if ($ids === []) {
			return true;
		}

		foreach ($ids as $id => $_) {
			if ($id !== ValueId::ENTRY && !ValueId::isAllocation($id)) {
				return true;
			}
		}

		return false;
	}

	// A call on another object that hands nothing traced runs on, unless its method never returns: a static call on a
	// named class, or a call of a name the hooks may take as terminating, is resolved to tell.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function neverReturns($call, Frame $frame): bool
	{
		$key = spl_object_id($call) . "\0" . $frame->getKey();
		if (isset($this->neverReturning[$key])) {
			return $this->neverReturning[$key];
		}

		if (
			!$call->name instanceof Identifier
			|| (!$call instanceof StaticCall && !$this->hooks->mayTerminate($call->name->toString()))
			|| ($call instanceof StaticCall && !$call->class instanceof Name)
		) {
			return $this->neverReturning[$key] = false;
		}

		$name = $call->name->toString();
		if ($call instanceof StaticCall) {
			$class = $call->class->toString();
			$receiver = $this->reflectionProvider->hasClass($class)
				&& !in_array(strtolower($class), ['self', 'static', 'parent'], true)
				? $this->reflectionProvider->getClass($class)
				: null;
		} else {
			$receiver = $this->hooks->receiverClass($call->var, $frame);
		}

		$target = $receiver === null ? null : $this->calls->nativeMethodOn($receiver, $name);

		return $this->neverReturning[$key] = $receiver !== null
			&& $target !== null
			&& ($this->declaresNever($target) || $this->hooks->terminates($target, $receiver, $frame));
	}

	// The paths on which the call hands over a traced value, or calls an object holding a handler whose body the trace
	// reads (an event it fires runs the handler), and those on which it does not.

	/**
	 * @param list<PathState> $states
	 * @return array{list<PathState>, list<PathState>}
	 */
	private function handing(CallLike $call, Frame $frame, array $states): array
	{
		$handing = [];
		$passing = [];
		foreach ($states as $state) {
			if ($this->hooks->handsOver($call, $frame, $state) || $this->holdsReadHandler($call, $frame, $state)) {
				$handing[] = $state;
			} else {
				$passing[] = $state;
			}
		}

		return [$handing, $passing];
	}

	private function holdsReadHandler(CallLike $call, Frame $frame, PathState $state): bool
	{
		if (!$call instanceof MethodCall && !$call instanceof NullsafeMethodCall) {
			return false;
		}

		foreach (Values::of($call->var, $frame, $state, $this->hooks) as $object => $_) {
			if (!Values::holdsFields($object, $this->hooks)) {
				continue;
			}

			foreach ($state->fields($object) as $held) {
				foreach ($held as $id => $__) {
					if (ValueId::isCallable($id) && $state->field($id, Values::READABLE) !== []) {
						return true;
					}
				}
			}
		}

		return false;
	}

	// An event of the receiver: each handler known runs as an arm the path may skip - those its class appends and those
	// code the trace reads appends to the object (held in its field) - and the handlers appended by code the trace does
	// not read are handed the arguments, the receiver only when an argument is it.

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 * @param list<PathState> $states
	 */
	private function event($call, ClassReflection $receiver, Frame $frame, array $states): ?Flow
	{
		$handlers = $this->hooks->eventHandlers($call, $receiver, $frame);
		if ($handlers === null) {
			return null;
		}

		$states = $this->appendedHandlers($handlers, $call, $frame, $this->handlers($handlers, $call, $frame, $states));

		$arguments = [];
		foreach ($call->getArgs() as $arg) {
			$arguments[] = $arg->value;
		}

		return $this->opaque($call, OpaqueCall::UNRESOLVED, null, $arguments, $frame, $states);
	}

	/**
	 * @param list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}> $own
	 * @param MethodCall|NullsafeMethodCall $call
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function appendedHandlers(array $own, $call, Frame $frame, array $states): array
	{
		if (!$call->name instanceof Identifier) {
			return $states;
		}

		$event = $call->name->toString();
		$ownNodes = [];
		foreach ($own as $entry) {
			// A handler written in a frame the trace is not running knows less of its captures than the same callable
			// held where the trace followed its creation.
			if (!isset($entry[2])) {
				$ownNodes[spl_object_id($entry[0])] = true;
			}
		}

		$reason = sprintf('in a handler of %s, which the event may not run', $frame->label());
		$hidden = "\0handlers:" . spl_object_id($call);
		$out = [];
		foreach ($states as $state) {
			$ids = [];
			foreach (Values::of($call->var, $frame, $state, $this->hooks) as $object => $_) {
				if (!Values::holdsFields($object, $this->hooks)) {
					continue;
				}

				foreach ($state->field($object, $event) as $id => $__) {
					if (
						ValueId::isCallable($id)
						&& isset($this->callables[$id])
						&& !isset($ownNodes[spl_object_id($this->callables[$id][0])])
					) {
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
				$call,
				$call->getArgs(),
				false,
				$reason,
				$frame,
				[$state->withLocal($frame->activation(), $hidden, $ids)],
				$this->handlerArguments,
			);
			foreach ($flow->states(Flow::NEXT) as $ran) {
				$out[] = $ran->withLocal($frame->activation(), $hidden, []);
			}
		}

		return $out;
	}

	/**
	 * @param list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}> $handlers
	 * @param MethodCall|NullsafeMethodCall $call
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function handlers(array $handlers, $call, Frame $frame, array $states): array
	{
		$reason = sprintf('in a handler of %s, which the event may not run', $frame->label());
		foreach ($handlers as $entry) {
			[$handler, $written] = $entry;
			$held = $entry[2] ?? [];
			$joined = Flow::of($states);
			if ($handler instanceof Closure || $handler instanceof ArrowFunction) {
				$flow = $this->runClosure($handler, $written, null, $call, $frame, $states, $held);
				foreach ($flow->buckets() as $bucket) {
					$joined->addAll(Flow::NEXT, $flow->states($bucket), $reason);
				}
			} else {
				foreach ($states as $state) {
					$target = $this->creationTarget($handler, $written, self::holding($state, $written, $held), null);
					$flow = $target === null ? new Flow() : $this->runTarget(
						$target,
						$call,
						$call->getArgs(),
						$frame,
						[$state],
					);
					foreach ($flow->buckets() as $bucket) {
						$joined->addAll(Flow::NEXT, $flow->states($bucket), $reason);
					}
				}
			}

			$states = $joined->states(Flow::NEXT);
		}

		return $states;
	}

	/**
	 * @param array<string, array<string, true>> $held
	 */
	private static function holding(PathState $state, Frame $frame, array $held): PathState
	{
		foreach ($held as $name => $ids) {
			$state = $state->withLocal($frame->activation(), $name, $ids);
		}

		return $state;
	}

	// An event of the traced object a framework fires where the trace does not read it: the handlers its first-party
	// bodies append run as arms the path may skip, with the arguments evaluated in the entry frame. Handlers appended by
	// code the trace does not read are not run.

	/**
	 * @param list<Expr> $arguments
	 * @param list<PathState> $states
	 */
	public function fireEvent(string $event, array $arguments, array $states): Flow
	{
		$args = [];
		foreach ($arguments as $argument) {
			$args[] = new Arg($argument);
		}

		$frame = new Frame($this->entryClass, $this->entryClass, $event, '', 'entry', new ClassMethod($event));
		$call = new MethodCall(new Variable('this'), new Identifier($event), $args);
		$handlers = $this->hooks->eventHandlers($call, $this->entryClass, $frame);

		return Flow::of(
			$handlers === null || $states === [] ? $states : $this->handlers($handlers, $call, $frame, $states),
		);
	}

	// The class a call on another object than $this names: an explicit class of a static call, or the receiver's
	// class as the domain types it.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function foreignReceiver($call, Frame $frame, PathState $state): ?ClassReflection
	{
		if ($call instanceof StaticCall) {
			if (!$call->class instanceof Name) {
				return $this->receiverClass($call->class, $frame, $state);
			}

			$name = $call->class->toString();
			if (in_array(strtolower($name), ['self', 'static', 'parent'], true)) {
				return null;
			}

			return $this->reflectionProvider->hasClass($name) ? $this->reflectionProvider->getClass($name) : null;
		}

		return $this->receiverClass($call->var, $frame, $state);
	}

	// A value that is the traced object dispatches on the traced class, one created with a traced value on the class
	// it was created of.
	private function receiverClass(Expr $receiver, Frame $frame, PathState $state): ?ClassReflection
	{
		$ids = Values::of($receiver, $frame, $state, $this->hooks);
		if (isset($ids[ValueId::ENTRY])) {
			return $this->entryClass;
		}

		$allocated = null;
		foreach ($ids as $id => $_) {
			$class = ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null;
			if ($class === null || ($allocated !== null && $allocated !== $class)) {
				$allocated = null;

				break;
			}

			$allocated = $class;
		}

		return $allocated !== null && $this->reflectionProvider->hasClass($allocated)
			? $this->reflectionProvider->getClass($allocated)
			: $this->hooks->receiverClass($receiver, $frame);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|New_ $call
	 * @param list<PathState> $states
	 */
	private function dispatch(
		ReflectionMethod $target,
		CallLike $call,
		Frame $frame,
		array $states,
		ClassReflection $entryClass,
		bool $foreign,
		?Expr $receiver
	): Flow
	{
		if ($this->hooks->skipsCall($target, $frame)) {
			return Flow::of($states);
		}

		if ($target->isAbstract() && !$foreign && $entryClass->isAbstract()) {
			return $this->runOn($target, $states);
		}

		$file = $target->getFileName();
		$modelled = null;
		if ($target->isAbstract() && !$call instanceof New_) {
			$modelled = $this->hooks->models($target, $entryClass, $frame);
			if ($modelled) {
				return $this->modelled($target, $call, $frame, $states);
			}
		}

		if ($file !== false && $this->boundary->isFirstParty($file)) {
			if (!$call instanceof New_ && $this->hooks->replaces($target, $entryClass, $frame)) {
				return $this->modelled($target, $call, $frame, $states);
			}

			$refusal = null;
			$flow = $this->enter($target, $file, $states, $frame, $call, $entryClass, $foreign, $receiver, $refusal);
			if ($flow === null) {
				return $this->opaque(
					$call,
					$refusal ?? OpaqueCall::UNREADABLE,
					self::methodLabel($target),
					self::handedBy($call, $frame),
					$frame,
					$states,
				);
			}

			return $this->hooks->terminates($target, $entryClass, $frame) ? self::ended($flow) : $flow;
		}

		if ($modelled ?? $this->hooks->models($target, $entryClass, $frame)) {
			return $call instanceof New_
				? $this->runOn($target, $states)
				: $this->modelled($target, $call, $frame, $states);
		}

		if ($target->isInternal()) {
			$declaring = $target->getDeclaringClass()->getName();
			if (
				!$call->isPartialFunctionApplication()
				&& $this->reflectionProvider->hasClass($declaring)
				&& $this->reflectionProvider->getClass($declaring)->hasNativeMethod($target->getName())
			) {
				$states = $this->keptCallables(
					$this->reflectionProvider->getClass($declaring)->getNativeMethod($target->getName())
						->getVariants()[0]->getParameters(),
					true,
					$call,
					$frame,
					$states,
				);
			}

			return $this->opaque(
				$call,
				OpaqueCall::UNREADABLE,
				self::methodLabel($target),
				self::internalHanded($target, $call, $frame),
				$frame,
				$states,
			);
		}

		$refusal = null;
		$flow = $file === false || !$this->boundary->isReadable($file)
			? null
			: $this->enter($target, $file, $states, $frame, $call, $entryClass, $foreign, $receiver, $refusal);
		$flow ??= $this->opaque(
			$call,
			$refusal ?? OpaqueCall::UNREADABLE,
			self::methodLabel($target),
			self::handedBy($call, $frame),
			$frame,
			$states,
		);

		return $this->declaresNever($target) || $this->hooks->terminates($target, $entryClass, $frame)
			? self::ended($flow)
			: $flow;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param list<PathState> $states
	 */
	private function modelled(ReflectionMethod $target, CallLike $call, Frame $frame, array $states): Flow
	{
		$flow = new Flow();
		$never = $this->declaresNever($target);
		foreach ($this->handedToModel($target, $call, $frame, $states) as $state) {
			$effect = $this->hooks->boundaryCall($target, $call, $frame, $state);
			if ($effect === null) {
				$flow->add($never ? Flow::THROW : Flow::NEXT, $state, '');

				continue;
			}

			$flow->add($effect[0], $effect[1], '');
			if (isset($effect[2])) {
				$flow->add(Flow::NEXT, $effect[2], '');
			}
		}

		return $flow;
	}

	// A hooked property read or written runs its hook as a call on the object would, a write with the value assigned
	// bound to the hook's parameter; what a `get` hook returns is the value of the read.

	/**
	 * @param list<PathState> $states
	 */
	private function propertyAccess(PropertyAccess $node, Frame $frame, array $states): Flow
	{
		$fetch = $node->getFetch();
		if (!$fetch->name instanceof Identifier) {
			return Flow::of($states);
		}

		$kind = $node->isWrite() ? 'set' : 'get';
		$name = $fetch->name->toString();
		$onThis = $fetch->var instanceof Variable && $fetch->var->name === 'this' && !$frame->isFree();
		$key = spl_object_id($fetch) . "\0" . $kind;
		$value = $node->getValue();
		$call = $this->hookCalls[$key] ??= new MethodCall(
			$fetch->var,
			new Identifier('$' . $name . '::' . $kind),
			$value === null ? [] : [new Arg($value)],
			$fetch->getAttributes(),
		);

		$out = new Flow();
		foreach ($states as $state) {
			$class = $onThis ? $frame->getEntryClass() : $this->receiverClass($fetch->var, $frame, $state);
			$hook = $class === null ? null : $this->hook($class, $name, $kind);
			if ($hook === null) {
				$magic = $class === null ? null : $this->magicAccess($class, $node, $name, $frame);
				if ($magic !== null) {
					$out->absorb($this->magicCall($magic, $frame, [$state]), self::reasonFor($frame));

					continue;
				}

				$out->add(Flow::NEXT, $state, '');

				continue;
			}

			if ($onThis) {
				$flow = $this->dispatch($hook, $call, $frame, [$state], $class, $frame->isForeign(), $fetch->var);
			} elseif ($this->hooks->handsOver($call, $frame, $state)) {
				$flow = $this->dispatch($hook, $call, $frame, [$state], $class, true, $fetch->var);
			} else {
				$out->add(Flow::NEXT, $state, '');

				continue;
			}

			$out->absorb($this->resultOf($flow, $call, $fetch, $frame), self::reasonFor($frame));
		}

		return $out;
	}

	// A method PHP calls by itself runs on the objects of the trace whose class declares it (the traced object, an
	// allocation): a call on any other object is handed nothing the trace follows.

	/**
	 * @param list<PathState> $states
	 */
	private function magicCall(MagicCall $node, Frame $frame, array $states): Flow
	{
		$call = $node->getCall();
		$method = $call->name instanceof Identifier ? $call->name->toString() : '';
		$out = new Flow();
		foreach ($states as $state) {
			$ids = Values::of($call->var, $frame, $state, $this->hooks);
			$class = null;
			foreach ($ids as $id => $_) {
				if ($id === ValueId::ENTRY || Values::holdsFields($id, $this->hooks)) {
					$class = $this->receiverClass($call->var, $frame, $state);

					break;
				}
			}

			if ($class === null || !$class->getNativeReflection()->hasMethod($method)) {
				$out->add(Flow::NEXT, $state, '');

				continue;
			}

			$out->absorb($this->callSite(new CallSite($call), $frame, [$state]), self::reasonFor($frame));
		}

		return $out;
	}

	// A property the class does not declare, read or written on an object of a class declaring `__get()` or
	// `__set()`, runs it; a property the domain names the getter or setter of (`TraceHooks::magicAccessor()`) runs that method.
	private function magicAccess(ClassReflection $class, PropertyAccess $node, string $name, Frame $frame): ?MagicCall
	{
		$method = $node->isWrite() ? '__set' : '__get';
		if (!$class->getNativeReflection()->hasMethod($method)) {
			return null;
		}

		// a declared property is read directly, unless it is a private one of another class than the one reading it
		for ($declaring = $class; $declaring !== null; $declaring = $declaring->getParentClass()) {
			$native = $declaring->getNativeReflection();
			if (!$native->hasProperty($name)) {
				continue;
			}

			$property = $native->getProperty($name);
			if (
				!$property->isPrivate()
				|| $property->getDeclaringClass()->getName() === $frame->getLexicalClass()->getName()
			) {
				return null;
			}
		}

		$fetch = $node->getFetch();
		$accessor = $this->hooks->magicAccessor($class, $name, $node->isWrite());
		if ($accessor !== null && $class->getNativeReflection()->hasMethod($accessor)) {
			$value = $node->getValue();

			return $this->magicAccesses[spl_object_id($fetch) . "\0" . $accessor] ??= new MagicCall(
				new MethodCall(
					$fetch->var,
					new Identifier($accessor),
					$node->isWrite() && $value !== null ? [new Arg($value, false, false, $fetch->getAttributes())] : [],
					$fetch->getAttributes(),
				),
			);
		}

		$key = spl_object_id($fetch) . "\0" . $method;
		$args = [new Arg(new String_($name), false, false, $fetch->getAttributes())];
		if ($node->isWrite()) {
			$args[] = new Arg(
				$node->getValue() ?? new ConstFetch(new Name('null')),
				false,
				false,
				$fetch->getAttributes(),
			);
		}

		return $this->magicAccesses[$key] ??= new MagicCall(
			new MethodCall($fetch->var, new Identifier($method), $args, $fetch->getAttributes()),
		);
	}

	private function hook(ClassReflection $class, string $property, string $kind): ?ReflectionMethod
	{
		$key = $class->getName() . "\0" . $property . "\0" . $kind;
		if (array_key_exists($key, $this->hookMethods)) {
			return $this->hookMethods[$key];
		}

		$native = $class->getNativeReflection();
		if (!$native->hasProperty($property)) {
			return $this->hookMethods[$key] = null;
		}

		$reflection = $native->getProperty($property);

		return $this->hookMethods[$key] = $reflection->hasHooks() ? ($reflection->getHooks()[$kind] ?? null) : null;
	}

	// `parent::$property::get()` and `::set()` in a hook run the parent's hook of the property.
	private function parentHook(StaticCall $call, Frame $frame): ?ReflectionMethod
	{
		$fetch = $call->class;
		if (
			!$fetch instanceof StaticPropertyFetch
			|| !$fetch->class instanceof Name
			|| $fetch->class->toLowerString() !== 'parent'
			|| !$fetch->name instanceof Identifier
			|| !$call->name instanceof Identifier
			|| $frame->isFree()
		) {
			return null;
		}

		$parent = $frame->getLexicalClass()->getParentClass();

		return $parent === null ? null : $this->hook($parent, $fetch->name->toString(), $call->name->toLowerString());
	}

	// A closure whose body is not read lets what it captured and its `$this` out of sight.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function unreadClosure(Frame $frame, array $states): array
	{
		$out = [];
		foreach ($states as $state) {
			$ids = Values::thisOf($frame, $state);
			foreach ($state->locals($frame->activation()) as $held) {
				$ids += $held;
			}

			$out[] = $ids === [] ? $state : $this->hooks->escaped($ids, $frame, $state);
		}

		return $out;
	}

	// A generator runs as its value is iterated: a call whose value is not iterated where it is made runs nothing there.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	private function deferred($node, ?CallLike $call): bool
	{
		return $call !== null
			&& !isset($this->iterated[spl_object_id($call)])
			&& $this->summaries->of($node)->isGenerator();
	}

	// The value of a call creating a generator is the generator, not what its body returns.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	private function generated(Flow $flow, $node, ?Frame $caller, ?CallLike $call): Flow
	{
		if ($caller === null || $call === null || !$this->summaries->of($node)->isGenerator()) {
			return $flow;
		}

		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$out->add($bucket, $state->withLocal($caller->activation(), ValueId::result($call), []), '');
			}
		}

		return $out;
	}

	// `clone($object, [...])` (PHP 8.5) is a clone of the object, the properties given stored into it: into the fields
	// of an object the trace keeps, out of sight otherwise.

	/**
	 * @param list<PathState> $states
	 */
	private function cloneWith(FuncCall $call, Frame $frame, array $states): Flow
	{
		$args = $call->getArgs();
		$out = new Flow();
		foreach ($states as $state) {
			$cloned = isset($args[0])
				? Values::allocations(
					Values::of($args[0]->value, $frame, $state, $this->hooks),
				)
				: [];
			$with = $args[1]->value ?? null;
			$stored = [];
			if ($with instanceof Expr\Array_ && $cloned !== []) {
				foreach ($with->items as $item) {
					$held = $this->held($item->value, $frame, $state);
					if (!$item->key instanceof AstNode\Scalar\String_) {
						$stored += $held;

						continue;
					}

					foreach ($cloned as $object => $_) {
						$state = $state->withField($object, $item->key->value, $held);
					}
				}
			} elseif ($with !== null) {
				$stored = $this->held($with, $frame, $state);
			}

			if ($stored !== []) {
				$state = $this->hooks->escaped($stored, $frame, $state);
			}

			$out->add(Flow::NEXT, $state->withLocal($frame->activation(), ValueId::result($call), $cloned), '');
		}

		return $out;
	}

	// A statement reaching the scope is handed what every local holds, what the arrays it passes to a scope function
	// hold, and `$this` when it is evaluated code; an included file is handed what its resolver's answer names, every
	// local and `$this` where the answer is unknown.
	private function exposedScope(Stmt $stmt, int $access, Frame $frame, PathState $state): PathState
	{
		$every = ($access & ScopeAccess::LOCALS) !== 0;
		$reach = ($access & ScopeAccess::INCLUDE) !== 0 ? $this->includeReach($stmt, $frame) : null;
		$ids = [];
		foreach ($state->locals($frame->activation()) as $name => $held) {
			if (strncmp($name, "\0", 1) !== 0 && ($every || ($reach !== null && $reach->reaches($name)))) {
				$ids += $held;
			}
		}

		if (($access & ScopeAccess::THIS) !== 0 || ($reach !== null && $reach->reaches(IncludeAnswer::THIS))) {
			$ids += Values::thisOf($frame, $state);
		}

		foreach (BodyNodes::find(
			[$stmt],
			static fn (AstNode $node): bool => $node instanceof FuncCall,
			true,
		) as $call) {
			if (
				$call instanceof FuncCall
				&& $call->name instanceof Name
				&& in_array(strtolower($call->name->toString()), ScopeAccess::FUNCTIONS, true)
				&& !$call->isPartialFunctionApplication()
			) {
				foreach ($call->getArgs() as $arg) {
					$ids += $this->held($arg->value, $frame, $state);
				}
			}
		}

		return $ids === [] ? $state : $this->hooks->exposed($ids, $stmt, $frame, $state);
	}

	// What the includes of the statement reach, whose dependencies the trace reads.
	private function includeReach(Stmt $stmt, Frame $frame): IncludeReach
	{
		$id = spl_object_id($stmt);
		if (isset($this->includeReaches[$id])) {
			return $this->includeReaches[$id];
		}

		$reach = IncludeReach::of($stmt, $frame, $this->summaries);
		foreach ($reach->getDependencies() as $file) {
			$this->readFiles[$file] = true;
		}

		return $this->includeReaches[$id] = $reach;
	}

	// The objects a value holds, an array literal's items included.

	/**
	 * @return array<string, true>
	 */
	private function held(Expr $expr, Frame $frame, PathState $state): array
	{
		if (!$expr instanceof Expr\Array_) {
			return Values::of($expr, $frame, $state, $this->hooks);
		}

		$ids = [];
		foreach ($expr->items as $item) {
			$ids += $this->held($item->value, $frame, $state);
		}

		return $ids;
	}

	// The paths running on from a call that never returns leave by a throw.
	private static function ended(Flow $flow): Flow
	{
		$flow->addAll(Flow::THROW, $flow->states(Flow::NEXT), '');
		$flow->take(Flow::NEXT);

		return $flow;
	}

	// A modelled call handed an object holding a traced value: the calls the model says it makes on the path run first
	// (a response sent, a factory a lazy read runs, whose result may become the call's value), and any other such object
	// is out of sight from there on.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function handedToModel(ReflectionMethod $target, CallLike $call, Frame $frame, array $states): array
	{
		if ($call->isPartialFunctionApplication()) {
			return $states;
		}

		$escaping = [];
		foreach ($states as $state) {
			$calledBack = [];
			$after = [$state];
			$results = null;
			foreach ($this->hooks->callsBack($target, $call, $frame, $state) as $index => $callBack) {
				[$receiver, $method] = $callBack;
				$arguments = $callBack[2] ?? [];
				$key = spl_object_id($call) . '#' . $index . '#' . $method . '#' . count($arguments);
				if (!isset($this->callbacks[$key]) && $receiver instanceof New_ && $method === '') {
					$this->callbacks[$key] = $receiver;
					$this->callbackCalls[spl_object_id($receiver)] = true;
				} elseif (!isset($this->callbacks[$key])) {
					$args = [];
					foreach ($arguments as $argument) {
						$args[] = new Arg($argument, false, false, $call->getAttributes());
					}

					$this->callbacks[$key] = new MethodCall(
						$receiver,
						new Identifier($method),
						$args,
						$call->getAttributes(),
					);
					$this->callbackCalls[spl_object_id($this->callbacks[$key])] = true;
				}

				$after = $this->callSite(new CallSite($this->callbacks[$key]), $frame, $after)->states(Flow::NEXT);
				$calledBack[spl_object_id($receiver)] = true;
				if (($callBack[3] ?? false) === true) {
					$results[] = $this->callbacks[$key];
				}
			}

			foreach ($after as $calledState) {
				if ($results !== null) {
					$activation = $frame->activation();
					$value = [];
					foreach ($results as $result) {
						$value += $calledState->local($activation, ValueId::result($result));
						$calledState = $calledState->withLocal($activation, ValueId::result($result), []);
					}

					$calledState = $calledState->withLocal($activation, ValueId::result($call), $value);
				}

				$escaping[] = $this->escapingArguments($call, $frame, $calledState, $calledBack);
			}
		}

		return $escaping;
	}

	/**
	 * @param array<int, true> $calledBack
	 */
	private function escapingArguments(CallLike $call, Frame $frame, PathState $state, array $calledBack): PathState
	{
		$holders = [];
		foreach ($call->getArgs() as $arg) {
			if (isset($calledBack[spl_object_id($arg->value)])) {
				continue;
			}

			foreach (Values::of($arg->value, $frame, $state, $this->hooks) as $id => $_) {
				if (Values::holdsFields($id, $this->hooks) && $state->fields($id) !== []) {
					$holders[$id] = true;
				}
			}
		}

		return $holders === [] ? $state : $this->hooks->escaped($holders, $frame, $state);
	}

	/**
	 * @param list<PathState> $states
	 */
	private function runOn(ReflectionMethod $target, array $states): Flow
	{
		$flow = new Flow();
		$flow->addAll($this->declaresNever($target) ? Flow::THROW : Flow::NEXT, $states, '');

		return $flow;
	}

	// A body a model calls back runs on its own: an object it creates is another one than the same `new` reached by an
	// ordinary call creates (a factory a lazy read runs, and the same factory called directly).
	private function calledBack(Frame $frame): bool
	{
		for ($current = $frame; $current !== null; $current = $current->getCaller()) {
			$call = $current->getCall();
			if ($call !== null && isset($this->callbackCalls[spl_object_id($call)])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function construction(New_ $call, Frame $frame, array $states): Flow
	{
		$class = null;
		if ($call->class instanceof Name) {
			$name = $call->class->toString();
			$lower = strtolower($name);
			if ($lower === 'self' || $lower === 'static') {
				$class = $lower === 'self' ? $frame->getLexicalClass() : $frame->getEntryClass();
			} elseif ($lower === 'parent') {
				$class = $frame->getLexicalClass()->getParentClass();
			} elseif ($this->reflectionProvider->hasClass($name)) {
				$class = $this->reflectionProvider->getClass($name);
			}
		}

		if ($class === null) {
			return $this->opaque($call, OpaqueCall::UNRESOLVED, null, self::handedBy($call, $frame), $frame, $states);
		}

		$id = ValueId::allocation(
			$class->getName(),
			$frame->getFile(),
			$call->getStartFilePos(),
			$this->calledBack($frame),
			$frame,
		);
		$object = [$id => true];
		$allocated = [];
		$untraced = [];
		foreach ($states as $state) {
			$domainObject = $this->hooks->allocation($call, $class, $id, $frame, $state);
			if ($domainObject === null) {
				$untraced[] = $state;
			} else {
				$allocated[] = $domainObject->withLocal($frame->activation(), ValueId::result($call), $object);
			}
		}

		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor === null) {
			$out = Flow::of($untraced);
			$out->addAll(Flow::NEXT, $allocated, self::reasonFor($frame));

			return $out;
		}

		[$handing, $passing] = $this->handing($call, $frame, $untraced);
		$out = Flow::of($passing);
		foreach ($handing as $state) {
			$allocated[] = $state->withLocal($frame->activation(), ValueId::result($call), $object);
		}

		if ($allocated !== []) {
			$out->absorb(
				$this->dispatch($constructor, $call, $frame, $allocated, $class, true, $call),
				self::reasonFor($frame),
			);
		}

		return $out;
	}

	// A closure handed to a call may run there, later, or never: its body runs as an arm the path may skip.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function closureArms(CallLike $call, Frame $frame, array $states): array
	{
		if ($call->isPartialFunctionApplication()) {
			return $states;
		}

		$reason = sprintf('in a callback %s passes to a call, which may not run it', $frame->label());
		foreach ($call->getArgs() as $position => $arg) {
			$closure = $arg->value;
			if (!$closure instanceof Closure && !$closure instanceof ArrowFunction) {
				continue;
			}

			if ($states !== [] && $this->rebinds($call, $arg, (int) $position, $frame, $states[0])) {
				$states = $this->rebound($closure, $frame, $states);

				continue;
			}

			$flow = $this->invokeClosure($closure, $frame->getLexicalClass(), $frame->getFile(), $states, $frame);
			$joined = Flow::of($states);
			foreach ($flow->buckets() as $bucket) {
				$joined->addAll(Flow::NEXT, $flow->states($bucket), $reason);
			}

			$states = $joined->states(Flow::NEXT);
		}

		return $states;
	}

	/**
	 * @param list<Expr> $handed
	 * @param list<PathState> $states
	 * @param OpaqueCall::* $reason
	 */
	private function opaque(
		CallLike $call,
		string $reason,
		?string $callee,
		array $handed,
		Frame $frame,
		array $states
	): Flow
	{
		if ($handed === []) {
			return Flow::of($states);
		}

		$opaque = new OpaqueCall($call, $reason, $callee, $handed);
		$flow = new Flow();
		foreach ($states as $state) {
			if ($reason !== OpaqueCall::UNBOUND && !$this->hooks->handsOver($call, $frame, $state)) {
				$flow->add(Flow::NEXT, $state, '');

				continue;
			}

			[$released, $state, $hidden] = $this->releasedHanded($handed, $frame, $state);
			$state = $this->hooks->opaqueCall(
				$hidden === [] ? $opaque : new OpaqueCall($call, $reason, $callee, $released),
				$frame,
				$state,
			);
			foreach ($hidden as $name) {
				$state = $state->withLocal($frame->activation(), $name, []);
			}

			$flow->add(Flow::NEXT, $state, '');
		}

		return $flow;
	}

	// Everything a call whose body is not read is handed: its receiver ($this for a call on self, static or
	// parent), its callee value, its arguments.

	/**
	 * @return list<Expr>
	 */
	private static function handedBy(CallLike $call, Frame $frame): array
	{
		$handed = [];
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$handed[] = $call->var;
		} elseif ($call instanceof StaticCall) {
			if ($call->class instanceof Expr) {
				$handed[] = $call->class;
			} elseif (!$frame->isFree()
				&& in_array(strtolower($call->class->toString()), ['self', 'static', 'parent'], true)) {
				$handed[] = new Variable('this', $call->getAttributes());
			}
		} elseif (($call instanceof FuncCall || $call instanceof New_) && !self::isNamed($call)) {
			$callee = $call instanceof FuncCall ? $call->name : $call->class;
			if ($callee instanceof Expr) {
				$handed[] = $callee;
			}
		}

		if (!$call->isPartialFunctionApplication()) {
			foreach ($call->getArgs() as $arg) {
				$handed[] = $arg->value;
			}
		}

		return $handed;
	}

	/**
	 * @param FuncCall|New_ $call
	 */
	private static function isNamed(CallLike $call): bool
	{
		return $call instanceof FuncCall ? $call->name instanceof Name : $call->class instanceof Name;
	}

	// The arguments an entered body does not bind to a parameter it traces: passed by reference, collected by a
	// variadic parameter, or unpacked.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @return list<Expr>
	 */
	private static function unboundArguments(CallLike $call, $node): array
	{
		if ($call->isPartialFunctionApplication()) {
			return [];
		}

		$byPosition = [];
		$byName = [];
		foreach ($node->params as $position => $param) {
			$unbound = $param->byRef || $param->variadic;
			$byPosition[$position] = [$unbound, $param->variadic];
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$byName[$param->var->name] = $unbound;
			}
		}

		$unbound = [];
		$last = $byPosition[count($byPosition) - 1] ?? null;
		foreach ($call->getArgs() as $position => $arg) {
			$variable = $arg->value instanceof Variable && is_string($arg->value->name) && $arg->value->name !== 'this';
			$parameter = $arg->name === null ? ($byPosition[$position] ?? null) : null;
			if ($variable && !$arg->unpack && $parameter !== null && !$parameter[1]) {
				continue;
			}

			if ($arg->unpack) {
				$unbound[] = $arg->value;

				continue;
			}

			if ($arg->name !== null) {
				if ($byName[$arg->name->toString()] ?? ($last !== null && $last[1])) {
					$unbound[] = $arg->value;
				}

				continue;
			}

			$parameter = $byPosition[$position] ?? ($last !== null && $last[1] ? $last : null);
			if ($parameter === null || $parameter[0]) {
				$unbound[] = $arg->value;
			}
		}

		return $unbound;
	}

	/**
	 * @param list<PathState> $states
	 * @param OpaqueCall::*|null $refusal
	 * @param array<int, array<string, true>> $parameters
	 */
	private function enter(
		ReflectionMethod $target,
		string $file,
		array $states,
		?Frame $caller,
		?CallLike $call,
		ClassReflection $entryClass,
		bool $foreign,
		?Expr $receiver,
		?string &$refusal,
		array $parameters = []
	): ?Flow
	{
		$standing = $file;
		$model = $this->summaries->modelOf($target);
		if ($model !== null) {
			[$file, $node] = $model;
			$startLine = $node->getStartLine();
		} else {
			$startLine = $target->getStartLine();
			$node = $startLine === false
				? null
				: $this->summaries->methodNode($file, $startLine, $target->getName())
					?? $this->summaries->methodNode($file, $startLine, CallResolver::bodyName($target));
		}

		$key = $file . ':' . (string) $startLine;
		if ($node === null || $node->stmts === null) {
			$refusal = OpaqueCall::UNREADABLE;

			return null;
		}

		if (in_array($key, $this->stack, true)) {
			if ($this->recorder !== null) {
				$this->recorder->recursionCut(self::methodLabel($target), $call);
			}

			return Flow::of($states);
		}

		if ($this->deferred($node, $call)) {
			$refusal = OpaqueCall::DEFERRED;

			return null;
		}

		if ($this->summaries->of($node)->jumps()) {
			$refusal = OpaqueCall::UNREADABLE;

			return null;
		}

		$vendor = !$this->boundary->isFirstParty($standing);
		if (!$this->withinBudget($vendor)) {
			$refusal = OpaqueCall::LIMIT;

			return null;
		}

		$declaringName = $target->getDeclaringClass()->getName();
		$lexical = $this->reflectionProvider->hasClass($declaringName)
			? $this->reflectionProvider->getClass($declaringName)
			: $entryClass;

		if (!$foreign) {
			$this->entered[self::methodKey($declaringName, $target->getName())] = true;
			if ($caller !== null && $call !== null && $caller->getKey() !== $key) {
				$this->called[self::methodKey($declaringName, $target->getName())] = true;
			}
		}

		$this->readFiles[$file] = true;

		$frame = new Frame(
			$entryClass,
			$lexical,
			$target->getName(),
			$file,
			$key,
			$node,
			$caller,
			$call,
			null,
			$foreign,
			null,
			$standing,
		);
		if ($this->recorder !== null) {
			$this->recorder->entered($frame, $model === null ? null : $file);
		}

		$entering = $this->bound($frame, $caller, $receiver, $states);
		foreach ($parameters as $position => $ids) {
			$param = $node->params[$position] ?? null;
			if ($param === null || !$param->var instanceof Variable || !is_string($param->var->name)) {
				continue;
			}

			foreach ($entering as $index => $state) {
				$entering[$index] = $state->withLocal($frame->activation(), $param->var->name, $ids);
			}
		}

		$flow = $this->leaving(
			$this->body($frame, $key, $vendor, $entering),
			$frame,
			$caller,
			$call,
		);

		$out = self::returning($this->generated($flow, $node, $caller, $call), self::reasonFor($frame));
		if ($this->declaresNever($target)) {
			$out->addAll(Flow::THROW, $out->states(Flow::NEXT), '');
			$out->take(Flow::NEXT);
		}

		return $caller === null || $call === null ? $out : $this->unbound($out, $call, $node, $caller);
	}

	// The locals a body starts with on each path: its parameters hold what the caller's arguments hold, and the $this
	// of a foreign body what its receiver holds in the caller. A promoted constructor parameter is stored into its field
	// too.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function bound(Frame $frame, ?Frame $caller, ?Expr $receiver, array $states): array
	{
		if ($caller === null) {
			return $states;
		}

		$node = $frame->getNode();
		$activation = $frame->activation();
		$bound = [];
		foreach ($states as $state) {
			$entering = $state;
			if ($frame->isForeign() && $receiver !== null) {
				$entering = $entering->withLocal(
					$activation,
					ValueId::THIS,
					Values::of($receiver, $caller, $state, $this->hooks),
				);
			}

			foreach ($node->params as $param) {
				if (!$param->var instanceof Variable || !is_string($param->var->name)) {
					continue;
				}

				$argument = $frame->boundParameter($param->var->name, $param->byRef);
				if ($argument === null || $argument[1] !== $caller) {
					continue;
				}

				$ids = Values::of($argument[0], $caller, $state, $this->hooks);
				$entering = $entering->withLocal($activation, $param->var->name, $ids);
				if ($param->flags === 0 || $ids === []) {
					continue;
				}

				foreach (Values::thisOf($frame, $entering) as $object => $_) {
					if (Values::holdsFields($object, $this->hooks)) {
						$entering = $entering->withField($object, $param->var->name, $ids);
					}
				}
			}

			$bound[] = $entering;
		}

		return $bound;
	}

	// The paths leaving a body drop its locals; what a returning path's body returned is the result of the call.
	private function leaving(Flow $flow, Frame $frame, ?Frame $caller, ?CallLike $call): Flow
	{
		$activation = $frame->activation();
		$written = $caller === null || $call === null ? [] : self::referencedArguments($frame);
		$callerActivation = $caller === null ? '' : $caller->activation();
		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$returned = $bucket === Flow::RETURN ? $state->local($activation, ValueId::RETURNED) : [];
				$items = $bucket === Flow::RETURN
					? Values::itemsOf(ValueId::RETURNED, $activation, $state)
					: null;
				if ($this->observer !== null) {
					$this->observer->left($frame, $state, $bucket === Flow::NEXT || $bucket === Flow::RETURN);
				}

				foreach ($written as $parameter => $argument) {
					$state = $state->withLocal($callerActivation, $argument, $state->local($activation, $parameter));
				}

				$state = $state->withoutActivation($activation);
				if ($returned !== [] && $caller !== null && $call !== null) {
					$state = $state->withLocal($caller->activation(), ValueId::result($call), $returned);
				} elseif ($returned !== []) {
					$state = $this->returnedOutside($returned, $frame, $state);
				}

				if ($items !== null) {
					$state = $this->returnedItems($items, $frame, $caller, $call, $state);
				}

				$out->add($bucket, $state, '');
			}
		}

		return $out;
	}

	// The by-reference parameters of a body entered through a call that the call binds to a local of the caller:
	// what the body leaves in the parameter is what the local holds after the call.

	/**
	 * @return array<string, string>
	 */
	private static function referencedArguments(Frame $frame): array
	{
		$written = [];
		foreach ($frame->getNode()->params as $param) {
			if (
				!$param->byRef
				|| $param->variadic
				|| !$param->var instanceof Variable
				|| !is_string($param->var->name)
			) {
				continue;
			}

			$argument = $frame->boundParameter($param->var->name, true);
			if (
				$argument !== null
				&& $argument[1] === $frame->getCaller()
				&& $argument[0] instanceof Variable
				&& is_string($argument[0]->name)
				&& $argument[0]->name !== 'this'
			) {
				$written[$param->var->name] = $argument[0]->name;
			}
		}

		return $written;
	}

	// An array whose items the trace keeps (ArrayLocals) returned to a call whose result is destructured or kept is
	// handed to it by key; returned anywhere else, its items are out of sight.

	/**
	 * @param array{array<string, true>, array<array-key, array<string, true>>} $items
	 */
	private function returnedItems(
		array $items,
		Frame $frame,
		?Frame $caller,
		?CallLike $call,
		PathState $state
	): PathState
	{
		if ($caller !== null && $call !== null && ArrayLocals::isConsumed($caller->getNode(), $call)) {
			return Values::withItems(ValueId::result($call), $items, $caller->activation(), $state);
		}

		$held = [];
		foreach ($items[1] as $ids) {
			$held += $ids;
		}

		unset($held[ValueId::ENTRY], $held[ValueId::UNKNOWN]);

		return $held === [] ? $state : $this->hooks->escaped($held, $frame, $state);
	}

	// An object holding a traced value that a body returns to a caller the trace does not read is out of sight.

	/**
	 * @param array<string, true> $returned
	 */
	private function returnedOutside(array $returned, Frame $frame, PathState $state): PathState
	{
		$holders = [];
		foreach ($returned as $id => $_) {
			if ((ValueId::isHolder($id) || Values::holdsFields($id, $this->hooks)) && $state->fields($id) !== []) {
				$holders[$id] = true;
			}
		}

		return $holders === [] ? $state : $this->hooks->escaped($holders, $frame, $state);
	}

	// A closure starts with what it captures from the frame it is written in: its `use` variables, or every variable
	// of an arrow function that is not its parameter, and the $this of that frame. A closure run after that frame
	// returned (an event handler) captures what any assignment of the frame's body may have left in a variable.

	/**
	 * @param Closure|ArrowFunction $closure
	 * @param list<PathState> $states
	 * @param array<string, array<string, true>> $held
	 * @return list<PathState>
	 */
	private function captured($closure, Frame $frame, Frame $enclosing, array $states, array $held = []): array
	{
		$activation = $frame->activation();
		$outer = $enclosing->activation();
		$live = isset($this->live[$outer]);
		$parameters = [];
		foreach ($closure->params as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$parameters[$param->var->name] = true;
			}
		}

		$bound = [];
		foreach ($states as $state) {
			$entering = $frame->isForeign()
				? $state->withLocal(
					$activation,
					ValueId::THIS,
					$held[ValueId::THIS] ?? $state->local($outer, ValueId::THIS),
				)
				: $state;
			$locals = $live ? $state->locals($outer) : $held + $this->environment($enclosing, $state);
			if ($closure instanceof ArrowFunction) {
				foreach ($locals as $name => $ids) {
					if (!isset($parameters[$name]) && strncmp($name, "\0", 1) !== 0) {
						$entering = $entering->withLocal($activation, $name, $ids);
					}
				}
			} else {
				foreach ($closure->uses as $use) {
					if (is_string($use->var->name)) {
						$entering = $entering->withLocal($activation, $use->var->name, $locals[$use->var->name] ?? []);
					}
				}
			}

			$bound[] = $entering;
		}

		return $bound;
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	private function environment(Frame $frame, PathState $state): array
	{
		$activation = $frame->activation();
		if (isset($this->environments[$activation])) {
			return $this->environments[$activation];
		}

		$node = $frame->getNode();
		$assigns = [];
		foreach (BodyNodes::find(
			$node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []),
			static fn (AstNode $candidate): bool => $candidate instanceof Assign
				&& $candidate->var instanceof Variable
				&& is_string($candidate->var->name),
		) as $assign) {
			if ($assign instanceof Assign && $assign->var instanceof Variable && is_string($assign->var->name)) {
				$assigns[] = [$assign->var->name, $assign];
			}
		}

		$environment = [];
		do {
			$probe = $state->withoutActivation($activation);
			foreach ($environment as $name => $ids) {
				$probe = $probe->withLocal($activation, $name, $ids);
			}

			$grew = false;
			foreach ($assigns as [$name, $assign]) {
				$held = $environment[$name] ?? [];
				$joined = $held + Values::of($assign, $frame, $probe, $this->hooks);
				if (count($joined) !== count($held)) {
					$environment[$name] = $joined;
					$grew = true;
				}
			}
		} while ($grew);

		return $this->environments[$activation] = $environment;
	}

	// What a closure assigns to a variable it captures by reference is what the enclosing frame's variable holds after.

	/**
	 * @param Closure|ArrowFunction $closure
	 */
	private static function capturedBack($closure, Frame $frame, Frame $enclosing, Flow $flow): Flow
	{
		if (!$closure instanceof Closure) {
			return $flow;
		}

		$byReference = [];
		foreach ($closure->uses as $use) {
			if ($use->byRef && is_string($use->var->name)) {
				$byReference[] = $use->var->name;
			}
		}

		if ($byReference === []) {
			return $flow;
		}

		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				foreach ($byReference as $name) {
					$state = $state->withLocal(
						$enclosing->activation(),
						$name,
						$state->local($frame->activation(), $name),
					);
				}

				$out->add($bucket, $state, '');
			}
		}

		return $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function body(Frame $frame, string $key, bool $vendor, array $states): Flow
	{
		$this->stack[] = $key;
		$this->vendorStack[] = $vendor;
		$this->bodiesEntered += count($states);
		$this->bodyEntries++;
		$activation = $frame->activation();
		$this->live[$activation] = ($this->live[$activation] ?? 0) + 1;
		if ($vendor) {
			$this->vendorEntries++;
		}

		try {
			return $this->program($this->summaries->of($frame->getNode())->getProgram(), $frame, $states);
		} finally {
			array_pop($this->stack);
			array_pop($this->vendorStack);
			$this->live[$activation]--;
			if ($this->live[$activation] === 0) {
				unset($this->live[$activation]);
			}
		}
	}

	private function withinBudget(bool $vendor): bool
	{
		if (count($this->stack) >= self::MAX_DEPTH || !$this->withinEntries()) {
			return false;
		}

		if (!$vendor) {
			return true;
		}

		$depth = 0;
		foreach ($this->vendorStack as $isVendor) {
			$depth += $isVendor ? 1 : 0;
		}

		return $depth < self::MAX_VENDOR_DEPTH && $this->vendorEntries < self::MAX_VENDOR_ENTRIES;
	}

	private function withinEntries(): bool
	{
		if ($this->bodyEntries < self::MAX_BODY_ENTRIES) {
			return true;
		}

		if ($this->spent === null) {
			$this->spent = sprintf('the trace entered %d bodies', self::MAX_BODY_ENTRIES);
			if ($this->hooks instanceof BudgetListener) {
				$this->hooks->budgetSpent($this->spent);
			}
		}

		return false;
	}

	// Why the trace stopped following calls before its end, null while it follows them.
	public function getSpent(): ?string
	{
		return $this->spent;
	}

	// What the entered body cannot see of its arguments may have changed when it returns.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	private function unbound(Flow $flow, CallLike $call, $node, Frame $caller): Flow
	{
		$handed = self::unboundArguments($call, $node);
		if ($handed === []) {
			return $flow;
		}

		$opaque = new OpaqueCall($call, OpaqueCall::UNBOUND, null, $handed);
		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$out->add($bucket, $this->hooks->opaqueCall($opaque, $caller, $state), '');
			}
		}

		return $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function functionCall(FuncCall $call, Frame $frame, array $states): Flow
	{
		if (!$call->name instanceof Name) {
			return $this->runCallableValue(
				$call->name,
				$call,
				$call->getArgs(),
				true,
				sprintf('in a callable %s calls, which may be another one', $frame->label()),
				$frame,
				$states,
			);
		}

		if ($call->name->toLowerString() === 'clone' && !$call->isPartialFunctionApplication()) {
			return $this->cloneWith($call, $frame, $states);
		}

		$word = ModelVocabulary::of($call);
		if ($word !== null) {
			return $this->opaque(
				$call,
				OpaqueCall::UNREADABLE,
				null,
				$word === ModelVocabulary::UNREAD ? self::handedBy($call, $frame) : [],
				$frame,
				$states,
			);
		}

		$function = $this->resolveFunction($call);
		if (in_array(
			strtolower($function === null ? $call->name->toString() : $function->getName()),
			self::ANALYSIS_ONLY_FUNCTIONS,
			true,
		)) {
			return Flow::of($states);
		}

		if ($function === null) {
			return $this->opaque($call, OpaqueCall::UNRESOLVED, null, self::handedBy($call, $frame), $frame, $states);
		}

		if ($function->getFileName() === null && !$call->isPartialFunctionApplication()) {
			$userFunction = $this->userFunction($function, $call, $frame, $states);
			if ($userFunction !== null) {
				return $userFunction;
			}

			$states = $this->keptCallables($function->getVariants()[0]->getParameters(), false, $call, $frame, $states);
		}

		$file = $function->getFileName();
		$label = $function->getName() . '()';
		if ($file !== null && $this->boundary->isFirstParty($file)) {
			$node = $this->summaries->functionNode($file, $function->getName());
			$refusal = null;
			$flow = $node === null
				? null
				: $this->enterFunction($function->getName(), $file, $node, $states, $frame, $call, $refusal);

			return $flow ?? $this->opaque(
				$call,
				$refusal ?? OpaqueCall::UNREADABLE,
				$label,
				self::handedBy($call, $frame),
				$frame,
				$states,
			);
		}

		[$states, $passing] = $this->handing($call, $frame, $states);
		$out = Flow::of($passing);
		if ($states !== []) {
			$out->absorb(
				$this->foreignFunction($function, $call, $file, $label, $frame, $states),
				self::reasonFor($frame),
			);
		}

		return self::returnsNever($function) ? self::ended($out) : $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function foreignFunction(
		FunctionReflection $function,
		FuncCall $call,
		?string $file,
		string $label,
		Frame $frame,
		array $states
	): Flow
	{
		if ($file === null) {
			return $this->opaque(
				$call,
				OpaqueCall::UNREADABLE,
				$label,
				$this->nativeHanded($function, $call, $frame),
				$frame,
				$states,
			);
		}

		$node = $this->boundary->isReadable($file) ? $this->summaries->functionNode($file, $function->getName()) : null;
		$refusal = null;
		$flow = $node === null
			? null
			: $this->enterFunction($function->getName(), $file, $node, $states, $frame, $call, $refusal);

		return $flow ?? $this->opaque(
			$call,
			$refusal ?? OpaqueCall::UNREADABLE,
			$label,
			self::handedBy($call, $frame),
			$frame,
			$states,
		);
	}

	// An internal function changes what it is handed only through a parameter taken by reference or a callable
	// it runs; one taking a callable may hand any of its arguments to it.

	/**
	 * @return list<Expr>
	 */
	private function nativeHanded(FunctionReflection $function, FuncCall $call, Frame $frame): array
	{
		$parameters = $function->getVariants()[0]->getParameters();
		foreach ($parameters as $parameter) {
			if (TypeCombinator::removeNull($parameter->getType())->isCallable()->yes()) {
				return self::handedBy($call, $frame);
			}
		}

		$handed = [];
		foreach ($call->getArgs() as $position => $arg) {
			$parameter = $arg->name === null ? ($parameters[$position] ?? null) : null;
			if ($arg->name !== null) {
				foreach ($parameters as $candidate) {
					$parameter = $candidate->getName() === $arg->name->toString() ? $candidate : $parameter;
				}
			}

			$parameter ??= $parameters !== [] && $parameters[count($parameters) - 1]->isVariadic()
				? $parameters[count($parameters) - 1]
				: null;
			if ($arg->unpack || ($parameter !== null && !$parameter->passedByReference()->no())) {
				$handed[] = $arg->value;
			}
		}

		return $handed;
	}

	// A method of an internal class changes what it is handed through a by-reference parameter or a callable it runs,
	// or by keeping it: an object of the reflection family keeps only what it reads, except where it writes a property,
	// calls a method or creates an object; any other internal object (`ArrayObject`) may hand it out again.

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|New_ $call
	 * @return list<Expr>
	 */
	private static function internalHanded(ReflectionMethod $target, CallLike $call, Frame $frame): array
	{
		$reflection = strncmp($target->getDeclaringClass()->getName(), 'Reflection', 10) === 0
			&& !in_array(strtolower($target->getName()), self::REFLECTION_WRITES, true);
		$parameters = $target->getParameters();
		foreach ($parameters as $parameter) {
			$type = $parameter->getType();
			$names = [];
			foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $member) {
				if ($member instanceof ReflectionNamedType) {
					$names[] = $member->getName();
				}
			}

			if (in_array('callable', $names, true) || in_array('Closure', $names, true)) {
				return self::handedBy($call, $frame);
			}
		}

		if (!$reflection) {
			return $call instanceof New_ ? self::handedBy($call, $frame) : self::argumentsOf($call);
		}

		$handed = [];
		$last = $parameters[count($parameters) - 1] ?? null;
		foreach ($call->getArgs() as $position => $arg) {
			$parameter = $parameters[$position] ?? ($last !== null && $last->isVariadic() ? $last : null);
			if ($arg->unpack || ($parameter !== null && $parameter->isPassedByReference())) {
				$handed[] = $arg->value;
			}
		}

		return $handed;
	}

	/**
	 * @return list<Expr>
	 */
	private static function argumentsOf(CallLike $call): array
	{
		$arguments = [];
		if (!$call->isPartialFunctionApplication()) {
			foreach ($call->getArgs() as $arg) {
				$arguments[] = $arg->value;
			}
		}

		return $arguments;
	}

	private function resolveFunction(FuncCall $call): ?FunctionReflection
	{
		$name = $call->name;
		if (!$name instanceof Name) {
			return null;
		}

		$candidates = [];
		$namespaced = $name->getAttribute('namespacedName');
		if ($namespaced instanceof Name) {
			$candidates[] = new FullyQualified($namespaced->toString());
		}

		$candidates[] = new FullyQualified($name->toString());
		foreach ($candidates as $candidate) {
			if ($this->reflectionProvider->hasFunction($candidate, null)) {
				return $this->reflectionProvider->getFunction($candidate, null);
			}
		}

		return null;
	}

	/**
	 * @param list<PathState> $states
	 * @param OpaqueCall::*|null $refusal
	 */
	private function enterFunction(
		string $name,
		string $file,
		Function_ $node,
		array $states,
		?Frame $caller,
		?CallLike $call,
		?string &$refusal
	): ?Flow
	{
		$key = $file . ':' . $node->getStartLine();
		if (in_array($key, $this->stack, true)) {
			if ($this->recorder !== null) {
				$this->recorder->recursionCut($name . '()', $call);
			}

			return Flow::of($states);
		}

		if ($this->deferred($node, $call)) {
			$refusal = OpaqueCall::DEFERRED;

			return null;
		}

		if ($this->summaries->of($node)->jumps()) {
			$refusal = OpaqueCall::UNREADABLE;

			return null;
		}

		$vendor = !$this->boundary->isFirstParty($file);
		if (!$this->withinBudget($vendor)) {
			$refusal = OpaqueCall::LIMIT;

			return null;
		}

		$this->entered[self::functionKey($name)] = true;
		if ($caller !== null && $call !== null) {
			$this->called[self::functionKey($name)] = true;
		}

		$this->readFiles[$file] = true;
		$free = self::freeClass($this->reflectionProvider);
		$frame = new Frame($free, $free, $name, $file, $key, $node, $caller, $call, $name . '()');
		if ($this->recorder !== null) {
			$this->recorder->entered($frame, null);
		}

		$flow = $this->leaving(
			$this->body($frame, $key, $vendor, $this->bound($frame, $caller, null, $states)),
			$frame,
			$caller,
			$call,
		);

		$out = self::returning($this->generated($flow, $node, $caller, $call), self::reasonFor($frame));
		if ($this->reflectionProvider->hasFunction(new FullyQualified($name), null)
			&& self::returnsNever($this->reflectionProvider->getFunction(new FullyQualified($name), null))) {
			$out->addAll(Flow::THROW, $out->states(Flow::NEXT), '');
			$out->take(Flow::NEXT);
		}

		return $caller === null || $call === null ? $out : $this->unbound($out, $call, $node, $caller);
	}

	private static function returnsNever(FunctionReflection $function): bool
	{
		$returnType = $function->getVariants()[0]->getReturnType();

		return $returnType instanceof NeverType && $returnType->isExplicit();
	}

	// A body's own returns run on in its caller; a break or continue cannot leave it.
	private static function returning(Flow $flow, string $reason): Flow
	{
		$out = new Flow();
		foreach ($flow->buckets() as $bucket) {
			if (strncmp($bucket, self::BREAK_PREFIX, 6) === 0 || strncmp($bucket, self::CONTINUE_PREFIX, 9) === 0) {
				continue;
			}

			$out->addAll($bucket === Flow::RETURN ? Flow::NEXT : $bucket, $flow->states($bucket), $reason);
		}

		return $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function branch(Branch $node, Frame $frame, array $states): Flow
	{
		$reason = self::reasonFor($frame);
		$out = new Flow();
		$switch = $node->getKind() === Branch::KIND_SWITCH;
		$expression = $node->getKind() === Branch::KIND_EXPRESSION;

		$testing = $states;
		$carry = [];
		foreach ($node->getArms() as $index => $arm) {
			$entry = $carry;
			$carry = [];
			if ($arm->getTest() !== [] && $testing !== []) {
				$tested = $this->program($arm->getTest(), $frame, $testing);
				$out->absorbExits($tested, $reason);
				$testing = $tested->states(Flow::NEXT);
			}

			$untaken = [];
			foreach ($testing as $state) {
				$condition = $arm->getCondition();
				$holds = $condition === null
					? ($expression ? null : true)
					: $this->hooks->condition($condition, $frame, $state);
				if ($holds !== false) {
					$entry[] = $state;
				}

				if ($holds !== true) {
					$untaken[] = $state;
				}
			}

			$testing = $untaken;
			if ($entry === []) {
				continue;
			}

			$flow = $this->recorder !== null
				? $this->recorded($node, $index, $frame, $entry, $arm->getBody())
				: $this->program($arm->getBody(), $frame, $entry);

			foreach ($flow->buckets() as $bucket) {
				$armStates = $flow->states($bucket);
				if ($bucket === Flow::NEXT && $arm->fallsThrough()) {
					$carry = $armStates;

					continue;
				}

				$out->addAll($switch ? self::leavingSwitch($bucket) : $bucket, $armStates, $reason);
			}
		}

		$out->addAll(Flow::NEXT, $carry, $reason);

		return $out;
	}

	// The arm of a branch or the body of a loop run with the recorder told of each path entering and leaving it.

	/**
	 * @param list<PathState> $states
	 * @param list<Node> $program
	 */
	private function recorded(Node $node, ?int $arm, Frame $frame, array $states, array $program): Flow
	{
		$recorder = $this->recorder;
		assert($recorder !== null);
		$entering = [];
		foreach ($states as $state) {
			$entering[] = $recorder->block($node, $arm, true, $frame, $state);
		}

		return $this->program($program, $frame, $entering)
			->mapped(static fn (PathState $state): PathState => $recorder->block($node, $arm, false, $frame, $state));
	}

	private static function leavingSwitch(string $bucket): string
	{
		if ($bucket === self::BREAK_PREFIX . '1' || $bucket === self::CONTINUE_PREFIX . '1') {
			return Flow::NEXT;
		}

		return self::outerJump($bucket);
	}

	/**
	 * @param list<PathState> $states
	 */
	private function loop(Loop $node, Frame $frame, array $states): Flow
	{
		if ($node->getUnrolled() !== null) {
			return $this->unrolled($node, $frame, $states);
		}

		$reason = self::reasonFor($frame);
		$entry = $states;
		$grew = false;
		do {
			$body = $this->recorder !== null
				? $this->recorded($node, null, $frame, $this->iterating($node, $frame, $entry), $node->getBody())
				: $this->program($node->getBody(), $frame, $this->iterating($node, $frame, $entry));
			$entry = self::carried($body, $frame, $entry, $node->getAssigned(), $grew);
		} while ($grew);

		$out = new Flow();
		if (!$node->runsAtLeastOnce()) {
			$out->addAll(Flow::NEXT, $states, $reason);
		}

		foreach ($body->buckets() as $bucket) {
			$leaving = $bucket === self::BREAK_PREFIX . '1' || $bucket === self::CONTINUE_PREFIX . '1'
				? Flow::NEXT
				: self::outerJump($bucket);
			$out->addAll($leaving, $body->states($bucket), $reason);
		}

		return $out;
	}

	// A foreach over a few literal items whose body leaves early nowhere runs the body once per item in their order, each
	// run with the loop's variables bound to the item's key and value, so what the body adds under them is added for
	// certain.

	/**
	 * @param list<PathState> $states
	 */
	private function unrolled(Loop $node, Frame $frame, array $states): Flow
	{
		$unrolled = $node->getUnrolled();
		assert($unrolled !== null);
		[$valueName, $keyName, $items] = $unrolled;
		$out = new Flow();
		foreach ($items as [$key, $value]) {
			$bound = $frame->withBoundLocals($keyName === null ? [$valueName => $value] : [
				$valueName => $value,
				$keyName => $key,
			]);
			$entering = [];
			foreach ($states as $state) {
				$state = $state->withLocal($frame->activation(), $valueName, $this->held($value, $frame, $state));
				$entering[] = $keyName === null ? $state : $state->withLocal($frame->activation(), $keyName, []);
			}

			$body = $this->program($node->getBody(), $bound, $entering);
			foreach ($body->buckets() as $bucket) {
				if ($bucket !== Flow::NEXT) {
					$out->addAll(self::outerJump($bucket), $body->states($bucket), self::reasonFor($frame));
				}
			}

			$states = $body->states(Flow::NEXT);
		}

		$out->addAll(Flow::NEXT, $states, self::reasonFor($frame));

		return $out;
	}

	// Each run of the body starts with the variables the loop assigns holding nothing traced, but a foreach value
	// one of the objects the iterated property holds.

	/**
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private function iterating(Loop $node, Frame $frame, array $states): array
	{
		if ($node->getAssigned() === []) {
			return $states;
		}

		$element = $node->getElement();
		$literal = $node->getLiteral();
		$iterating = [];
		foreach ($states as $state) {
			$elements = $element === null
				? []
				: ($element[1] instanceof PropertyFetch
					? Values::of($element[1], $frame, $state, $this->hooks)
					: $this->hooks->iterated($element[1], $frame, $state));
			$items = $literal === null ? [ValueId::UNKNOWN => true] : $this->held($literal, $frame, $state);
			foreach ($node->getAssigned() as $name) {
				$state = $state->withLocal($frame->activation(), $name, $items);
			}

			$iterating[] = $element === null
				? $state
				: $state->withLocal(
					$frame->activation(),
					$element[0],
					$elements === [] ? [ValueId::UNKNOWN => true] : $elements,
				);
		}

		return $iterating;
	}

	// The body runs once, so a value a run leaves in a local for the next one is added to what the locals hold entering
	// it, and the body runs again, until no local gains a value. The variables the loop assigns start each run anew.

	/**
	 * @param list<PathState> $entry
	 * @param list<string> $assigned
	 * @return list<PathState>
	 */
	private static function carried(Flow $body, Frame $frame, array $entry, array $assigned, bool &$grew): array
	{
		$activation = $frame->activation();
		$carried = [];
		$heap = [];
		foreach ([Flow::NEXT, self::CONTINUE_PREFIX . '1'] as $bucket) {
			foreach ($body->states($bucket) as $state) {
				foreach ($state->locals($activation) as $name => $ids) {
					$carried[$name] = ($carried[$name] ?? []) + $ids;
				}

				foreach ($assigned as $name) {
					unset($carried[$name]);
				}

				$heap = PathState::unionLocals($heap, $state->getHeap());
			}
		}

		$back = null;
		foreach ([Flow::NEXT, self::CONTINUE_PREFIX . '1'] as $bucket) {
			foreach ($body->states($bucket) as $state) {
				$back = $back === null ? $state->getDomain() : $back->joinedWith($state->getDomain(), '');
			}
		}

		$grew = false;
		$widened = [];
		foreach ($entry as $state) {
			$domain = $state->getDomain();
			if ($back !== null && $domain instanceof ConvergingState && !$domain->covers($back)) {
				$state = $state->withDomain($domain->joinedWith($back, ''));
				$grew = true;
			}

			$grown = $state->withHeap($heap);
			if ($grown !== $state && $grown->getHeap() !== $state->getHeap()) {
				$state = $grown;
				$grew = true;
			}

			foreach ($carried as $name => $ids) {
				$held = $state->local($activation, $name);
				$joined = $held + $ids;
				if (count($joined) !== count($held)) {
					$state = $state->withLocal($activation, $name, $joined);
					$grew = true;
				}
			}

			$widened[] = $state;
		}

		return $widened;
	}

	private static function outerJump(string $bucket): string
	{
		foreach ([self::BREAK_PREFIX, self::CONTINUE_PREFIX] as $prefix) {
			if (strncmp($bucket, $prefix, strlen($prefix)) === 0) {
				return $prefix . (string) max(1, (int) substr($bucket, strlen($prefix)) - 1);
			}
		}

		return $bucket;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function tryNode(TryNode $node, Frame $frame, array $states): Flow
	{
		$reason = self::reasonFor($frame);
		$catches = $node->getCatches();
		$collecting = $catches !== [] && $states !== [] && $states[0]->getDomain() instanceof ConvergingState;
		if ($collecting) {
			$this->tries[] = [$frame->activation(), []];
		}

		$body = $this->program($node->getBody(), $frame, $states);
		$within = [];
		if ($collecting) {
			$try = array_pop($this->tries);
			$within = $try[1];
			$this->collected($frame, $within);
		}

		$out = new Flow();

		foreach ($body->buckets() as $bucket) {
			if ($bucket === Flow::THROW && $catches !== []) {
				continue;
			}

			$out->addAll($bucket, $body->states($bucket), $reason);
		}

		if ($catches !== []) {
			$types = $node->getTypes();
			$uncaught = $body->states(Flow::THROW);
			foreach ($catches as $index => $catch) {
				$caught = new Flow();
				$caught->addAll(Flow::NEXT, $states, $reason);
				$caught->addAll(Flow::NEXT, $within, $reason);
				$passing = [];
				foreach ($uncaught as $state) {
					$matches = $this->catches($types[$index] ?? [], $state->getVar(self::THROWN));
					if ($matches !== false) {
						$caught->add(Flow::NEXT, $state->withoutVar(self::THROWN), $reason);
					}

					if ($matches !== true) {
						$passing[] = $state;
					}
				}

				$uncaught = $passing;
				$flow = $this->program($catch, $frame, $caught->states(Flow::NEXT));
				foreach ($flow->buckets() as $bucket) {
					$out->addAll($bucket, $flow->states($bucket), $reason);
				}
			}

			$out->addAll(Flow::THROW, $uncaught, $reason);
		}

		$finally = $node->getFinally();
		if ($finally === null) {
			return $out;
		}

		// A finally block runs on every way out of the try but exit; one it leaves by itself replaces the pending one.
		$left = new Flow();
		foreach ($out->buckets() as $bucket) {
			if ($bucket === Flow::EXIT) {
				$left->addAll($bucket, $out->states($bucket), $reason);

				continue;
			}

			$after = $this->program($finally, $frame, $out->states($bucket));
			foreach ($after->buckets() as $leaving) {
				$left->addAll($leaving === Flow::NEXT ? $bucket : $leaving, $after->states($leaving), $reason);
			}
		}

		return $left;
	}

	// Whether a catch of the classes catches what a path throws: true when it provably does, false when it provably
	// does not, null when the thrown class or a caught one is not known.

	/**
	 * @param list<string> $types
	 */
	private function catches(array $types, ?string $thrown): ?bool
	{
		$maybe = false;
		foreach ($types as $type) {
			if (strtolower(ltrim($type, '\\')) === 'throwable') {
				return true;
			}

			if (
				$thrown === null
				|| !$this->reflectionProvider->hasClass($thrown)
				|| !$this->reflectionProvider->hasClass($type)
			) {
				$maybe = true;

				continue;
			}

			$caught = $this->reflectionProvider->getClass($type);
			$class = $this->reflectionProvider->getClass($thrown);
			if ($class->getName() === $caught->getName() || $class->isSubclassOfClass($caught)) {
				return true;
			}
		}

		return $maybe ? null : false;
	}

	// The paths a statement or call of a try body leaves: any of them may be where a call throws, for a domain that asks
	// for it.

	/**
	 * @param list<PathState> $states
	 */
	private function collected(Frame $frame, array $states): void
	{
		$top = count($this->tries) - 1;
		if ($top < 0 || $this->tries[$top][0] !== $frame->activation()) {
			return;
		}

		foreach ($states as $state) {
			$this->tries[$top][1][] = $state;
		}
	}

	private static function jumpBucket(Jump $node): string
	{
		switch ($node->getKind()) {
			case Jump::RETURN:
				return Flow::RETURN;
			case Jump::THROW:
				return Flow::THROW;
			case Jump::EXIT:
				return Flow::EXIT;
			case Jump::BREAK:
				return self::BREAK_PREFIX . (string) $node->getLevels();
			default:
				return self::CONTINUE_PREFIX . (string) $node->getLevels();
		}
	}

	private static function reasonFor(Frame $frame): string
	{
		return 'conditionally in ' . $frame->label();
	}

	private function declaresNever(ReflectionMethod $target): bool
	{
		$declaringName = $target->getDeclaringClass()->getName();
		$key = self::methodKey($declaringName, $target->getName());
		if (isset($this->never[$key])) {
			return $this->never[$key];
		}

		if (!$this->reflectionProvider->hasClass($declaringName)) {
			return $this->never[$key] = false;
		}

		$class = $this->reflectionProvider->getClass($declaringName);
		if (!$class->hasNativeMethod($target->getName())) {
			return $this->never[$key] = false;
		}

		$returnType = $class->getNativeMethod($target->getName())->getVariants()[0]->getReturnType();

		return $this->never[$key] = $returnType instanceof NeverType && $returnType->isExplicit();
	}

}
