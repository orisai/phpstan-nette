<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Ir\Branch;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Ir\Jump;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Ir\Loop;
use OriPhpstan\Nette\Tracing\Ir\Node;
use OriPhpstan\Nette\Tracing\Ir\TryNode;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\NeverType;
use ReflectionMethod;
use stdClass;
use function array_pop;
use function count;
use function in_array;
use function max;
use function spl_object_id;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;

// Runs summarised programs for one class over a set of paths, entering the first-party methods and functions their
// calls resolve to and leaving every other call to the hooks. Paths forking on the lifecycle variables stay apart;
// the rest joins at the end of every branch, loop and try.
final class Composer
{

	private const MAX_DEPTH = 64;

	private const BREAK_PREFIX = 'break:';

	private const CONTINUE_PREFIX = 'continue:';

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private TraceHooks $hooks;

	private ClassReflection $entryClass;

	/** @var list<string> */
	private array $stack = [];

	/** @var array<string, true> */
	private array $entered = [];

	/** @var array<string, true> */
	private array $called = [];

	/** @var array<string, true> */
	private array $readFiles = [];

	/** @var array<string, bool> */
	private array $never = [];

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

	public function getEntryClass(): ClassReflection
	{
		return $this->entryClass;
	}

	// The bodies entered so far, by declaring class and lower-cased method name.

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
		return $this->enterFunction($name, $file, $node, $states);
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
		$frame = new Frame($free, $free, $node->name->toString(), $file, $key, $node, null, null, $label);
		$this->stack[] = $key;
		try {
			$flow = $this->program($this->summaries->of($node)->getProgram(), $frame, $states);
		} finally {
			array_pop($this->stack);
		}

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

	/**
	 * @param list<PathState> $states
	 */
	public function invoke(ReflectionMethod $target, array $states): Flow
	{
		$file = $target->getFileName();
		if (
			$file === false
			|| !$this->boundary->enters($file, $target->getDeclaringClass()->getName(), $target->getName())
		) {
			return Flow::of($states);
		}

		return $this->enter($target, $file, $states);
	}

	/**
	 * @param Closure|ArrowFunction $closure
	 * @param list<PathState> $states
	 */
	public function invokeClosure($closure, ClassReflection $lexicalClass, string $file, array $states): Flow
	{
		$frame = new Frame(
			$this->entryClass,
			$lexicalClass,
			'{closure}',
			$file,
			'closure:' . spl_object_id($closure),
			$closure,
		);
		$flow = $this->program($this->summaries->of($closure)->getProgram(), $frame, $states);

		return self::returning($flow, self::reasonFor($frame));
	}

	/**
	 * @param list<Node> $program
	 * @param list<PathState> $states
	 */
	public function program(array $program, Frame $frame, array $states): Flow
	{
		$reason = self::reasonFor($frame);
		$out = new Flow();
		foreach ($program as $node) {
			if ($states === []) {
				break;
			}

			if ($node instanceof Leaf) {
				$next = [];
				foreach ($states as $state) {
					$next[] = $this->hooks->leaf($node->getStmt(), $frame, $state);
				}

				$states = $next;

				continue;
			}

			if ($node instanceof Jump) {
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
			} else {
				continue;
			}

			$out->absorbExits($flow, $reason);
			$states = $flow->states(Flow::NEXT);
		}

		$out->addAll(Flow::NEXT, $states, $reason);

		return $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function callSite(CallSite $node, Frame $frame, array $states): Flow
	{
		$call = $node->getCall();
		if ($call instanceof FuncCall) {
			return $this->functionCall($call, $frame, $states);
		}

		$target = $this->calls->resolve($call, $frame->getEntryClass(), $frame->getLexicalClass());
		if ($target === null || $this->hooks->skipsCall($target, $frame)) {
			return Flow::of($states);
		}

		$file = $target->getFileName();
		if (
			$file !== false
			&& $this->boundary->enters($file, $target->getDeclaringClass()->getName(), $target->getName())
		) {
			$flow = $this->enter($target, $file, $states, $frame, $call);
			if ($this->hooks->terminates($target, $frame)) {
				$flow->addAll(Flow::THROW, $flow->states(Flow::NEXT), '');
				$flow->take(Flow::NEXT);
			}

			return $flow;
		}

		$flow = new Flow();
		$never = $this->declaresNever($target);
		foreach ($states as $state) {
			$effect = $this->hooks->boundaryCall($target, $call, $frame, $state);
			if ($effect === null) {
				$flow->add($never ? Flow::THROW : Flow::NEXT, $state, '');

				continue;
			}

			$flow->add($effect[0], $effect[1], '');
		}

		return $flow;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function enter(
		ReflectionMethod $target,
		string $file,
		array $states,
		?Frame $caller = null,
		?CallLike $call = null
	): Flow
	{
		$startLine = $target->getStartLine();
		$node = $startLine === false ? null : ($this->summaries->methodNodesByLine($file)[$startLine] ?? null);
		$key = $file . ':' . (string) $startLine;
		if (
			$node === null
			|| $node->stmts === null
			|| in_array($key, $this->stack, true)
			|| count($this->stack) >= self::MAX_DEPTH
		) {
			return Flow::of($states);
		}

		$declaringName = $target->getDeclaringClass()->getName();
		$lexical = $this->reflectionProvider->hasClass($declaringName)
			? $this->reflectionProvider->getClass($declaringName)
			: $this->entryClass;

		$this->entered[self::methodKey($declaringName, $target->getName())] = true;
		if ($caller !== null && $call !== null && $caller->getKey() !== $key) {
			$this->called[self::methodKey($declaringName, $target->getName())] = true;
		}

		$this->readFiles[$file] = true;

		$frame = new Frame($this->entryClass, $lexical, $target->getName(), $file, $key, $node, $caller, $call);
		$this->stack[] = $key;
		try {
			$flow = $this->program($this->summaries->of($node)->getProgram(), $frame, $states);
		} finally {
			array_pop($this->stack);
		}

		$out = self::returning($flow, self::reasonFor($frame));
		if ($this->declaresNever($target)) {
			$out->addAll(Flow::THROW, $out->states(Flow::NEXT), '');
			$out->take(Flow::NEXT);
		}

		return $out;
	}

	/**
	 * @param list<PathState> $states
	 */
	private function functionCall(FuncCall $call, Frame $frame, array $states): Flow
	{
		$function = $this->resolveFunction($call);
		$file = $function === null ? null : $function->getFileName();
		if ($function === null || $file === null || !$this->boundary->isFirstParty($file)) {
			$flow = new Flow();
			$flow->addAll($function !== null && self::returnsNever($function) ? Flow::THROW : Flow::NEXT, $states, '');

			return $flow;
		}

		$node = $this->summaries->functionNode($file, $function->getName());
		if ($node === null) {
			return Flow::of($states);
		}

		return $this->enterFunction($function->getName(), $file, $node, $states, $frame, $call);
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
	 */
	private function enterFunction(
		string $name,
		string $file,
		Function_ $node,
		array $states,
		?Frame $caller = null,
		?CallLike $call = null
	): Flow
	{
		$key = $file . ':' . $node->getStartLine();
		if (in_array($key, $this->stack, true) || count($this->stack) >= self::MAX_DEPTH) {
			return Flow::of($states);
		}

		$this->entered[self::functionKey($name)] = true;
		if ($caller !== null && $call !== null) {
			$this->called[self::functionKey($name)] = true;
		}

		$this->readFiles[$file] = true;
		$free = self::freeClass($this->reflectionProvider);
		$frame = new Frame($free, $free, $name, $file, $key, $node, $caller, $call, $name . '()');
		$this->stack[] = $key;
		try {
			$flow = $this->program($this->summaries->of($node)->getProgram(), $frame, $states);
		} finally {
			array_pop($this->stack);
		}

		$out = self::returning($flow, self::reasonFor($frame));
		if ($this->reflectionProvider->hasFunction(new FullyQualified($name), null)
			&& self::returnsNever($this->reflectionProvider->getFunction(new FullyQualified($name), null))) {
			$out->addAll(Flow::THROW, $out->states(Flow::NEXT), '');
			$out->take(Flow::NEXT);
		}

		return $out;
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

		foreach ($states as $state) {
			$carry = [];
			$open = true;
			foreach ($node->getArms() as $arm) {
				$entry = $carry;
				$carry = [];
				if ($open) {
					$condition = $arm->getCondition();
					if ($condition === null) {
						$holds = $expression ? null : true;
					} else {
						$holds = $this->hooks->condition($condition, $frame, $state);
					}

					if ($holds !== false) {
						$entry[] = $state;
					}

					if ($holds === true) {
						$open = false;
					}
				}

				if ($entry === []) {
					continue;
				}

				$flow = $this->program($arm->getBody(), $frame, $entry);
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
		}

		return $out;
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
		$reason = self::reasonFor($frame);
		$body = $this->program($node->getBody(), $frame, $states);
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
		$body = $this->program($node->getBody(), $frame, $states);
		$out = new Flow();
		$catches = $node->getCatches();

		foreach ($body->buckets() as $bucket) {
			if ($bucket === Flow::THROW && $catches !== []) {
				continue;
			}

			$out->addAll($bucket, $body->states($bucket), $reason);
		}

		if ($catches !== []) {
			$caught = new Flow();
			$caught->addAll(Flow::NEXT, $states, $reason);
			$caught->addAll(Flow::NEXT, $body->states(Flow::THROW), $reason);
			$catchInput = $caught->states(Flow::NEXT);
			foreach ($catches as $catch) {
				$flow = $this->program($catch, $frame, $catchInput);
				foreach ($flow->buckets() as $bucket) {
					$out->addAll($bucket, $flow->states($bucket), $reason);
				}
			}
		}

		$finally = $node->getFinally();
		if ($finally === null) {
			return $out;
		}

		$after = $this->program($finally, $frame, $out->states(Flow::NEXT));
		$out->take(Flow::NEXT);
		foreach ($after->buckets() as $bucket) {
			$out->addAll($bucket, $after->states($bucket), $reason);
		}

		return $out;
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
