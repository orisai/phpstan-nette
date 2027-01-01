<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\SubclassUniverse;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Nette\Support\MagicProperties;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce as BinaryCoalesce;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function realpath;
use function sprintf;
use function strtolower;

/**
 * Traces a body on its own, from a state in which nothing is known of its parameters, as the component attachment
 * domain over the tracing core: what each parent accessor called in it may find its receiver attached to.
 */
final class AttachmentTracer
{

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private ?SubclassUniverse $universe = null;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private NetteModel $nette;

	private OpenQuestions $questions;

	/** @var array<string, AttachmentTrace> */
	private array $traces = [];

	/** @var array<string, bool> */
	private array $judged = [];

	/** @var array<string, AttachmentConstruction> */
	private array $constructions = [];

	/**
	 * The construction scripts traced, kept alive: the method summaries know a body by its node's identity, which a
	 * node created once the script is freed would take.
	 *
	 * @var array<string, Function_>
	 *
	 * @phpstan-ignore shipmonk.deadProperty.neverRead (kept for its nodes' identities only)
	 */
	private array $scripts = [];

	private ?Finality $finality;

	/**
	 * @param list<string> $firstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		OpenQuestions $questions,
		array $firstPartyPaths,
		array $earlyTerminatingMethodCalls = [],
		?Finality $finality = null
	)
	{
		$this->finality = $finality;
		$this->questions = $questions;
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->calls = new CallResolver();
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->nette = new NetteModel($earlyTerminatingMethodCalls);
	}

	public function isFirstParty(string $file): bool
	{
		return $this->boundary->isFirstParty($file);
	}

	/**
	 * Whether a body's accessor calls may find a receiver detached: one is called on another object than $this, or the
	 * body names a call detaching one.
	 */
	public function judges(FunctionLike $node, string $file): bool
	{
		$key = $file . "\0" . $node->getStartFilePos();
		if (isset($this->judged[$key])) {
			return $this->judged[$key];
		}

		$judges = false;
		$properties = MagicProperties::readingOneOf(ParentAccessors::methodNames());
		foreach (self::calls($node->getStmts() ?? []) as $call) {
			if (
				$call instanceof Expr\PropertyFetch
				&& $call->name instanceof Identifier
				&& isset($properties[$call->name->toString()])
				&& !($call->var instanceof Variable && $call->var->name === 'this')
			) {
				$judges = true;

				break;
			}

			if (!$call instanceof MethodCall || !$call->name instanceof Identifier) {
				continue;
			}

			$name = $call->name->toString();
			if (
				in_array($name, [AttachmentTransitions::SET_PARENT, AttachmentTransitions::REMOVE_COMPONENT], true)
				|| (
					isset(ParentAccessors::methodNames()[$name])
					&& !($call->var instanceof Variable && $call->var->name === 'this')
				)
			) {
				$judges = true;

				break;
			}
		}

		return $this->judged[$key] = $judges;
	}

	/**
	 * The trace of the method or function a scope is in, its body read again by the method summaries; none inside a
	 * closure.
	 */
	public function traceAt(Scope $scope): ?AttachmentTrace
	{
		$body = $scope->isInAnonymousFunction() ? null : $this->bodyAt($scope);

		return $body === null
			? null
			: $this->trace($scope->isInClass() ? $scope->getClassReflection() : null, $body[0], $body[1], $scope);
	}

	/**
	 * The trace of the body at the scope, whose file depends on every other first-party file the trace read.
	 */
	public function trackedTraceAt(Scope $scope): ?AttachmentTrace
	{
		$trace = $this->traceAt($scope);
		foreach ($trace === null ? [] : $trace->getReadFiles() as $file) {
			if (
				$file !== $scope->getFile()
				&& $this->isFirstParty($file)
				&& $scope instanceof DependencyTracker
			) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		return $trace;
	}

	/**
	 * The values the assignments of a local give it or an item of it before the node, in an anonymous function every
	 * assignment of a local of that name in the body declaring it.
	 *
	 * @param ClassMethod|null $body the body of the scope where the tracing does not read its file
	 * @return list<Expr>
	 */
	public function valuesOf(string $variable, Node $at, Scope $scope, ?ClassMethod $body = null): array
	{
		$body ??= $scope->getFunction() === null
			? $this->summaries->scriptNode($scope->getFile())
			: ($this->bodyAt($scope)[0] ?? $this->hookAt($scope->getFile(), $at));
		if ($body === null) {
			return []; // @codeCoverageIgnore a function, a method or a hook of the file, or the template's body given
		}

		$flow = VariableEffects::of($body)->flow();
		$at = $flow->knows($at) ? $at : self::sameIn($body, $at);
		$writes = [];
		if ($flow->knows($at)) {
			foreach ($flow->reachingWrites($at, $variable, null, true)->getEffects() as $effect) {
				$writes[] = $effect->getPoint()->getNode();
			}
		} else {
			$writes = (new NodeFinder())->find(
				$body->getStmts() ?? [],
				static fn (Node $node): bool => self::writes($node, $variable),
			);
		}

		$values = [];
		foreach ($writes as $write) {
			if (self::isAssignment($write)) {
				$values = [...$values, ...self::alternatives($write->expr)];
			}
		}

		return $values;
	}

	/**
	 * The expression every path to the node assigns to a local last, null where another write may be the last.
	 */
	public function assignedTo(string $variable, Node $at, Scope $scope): ?Expr
	{
		$body = $scope->isInAnonymousFunction() ? null : ($this->bodyAt($scope)[0] ?? null);
		if ($body === null) {
			return null;
		}

		$flow = VariableEffects::of($body)->flow();
		$at = self::sameIn($body, $at);
		if (!$flow->knows($at)) {
			return null; // @codeCoverageIgnore the body holds the node the scope is at
		}

		$writes = $flow->reachingWrites($at, $variable);
		$effects = $writes->getEffects();
		if (count($effects) !== 1 || $writes->getPartial() !== [] || $writes->getUndefined() !== Tier::NEVER) {
			return null;
		}

		$write = $effects[0]->getPoint()->getNode();

		return $write instanceof Assign && $write->var instanceof Variable && $write->var->name === $variable
			? $write->expr
			: null;
	}

	/** The body of the property hook the node is in. */
	private function hookAt(string $file, Node $at): ?ClassMethod
	{
		foreach ($this->summaries->methodNodes($file) as [$method]) {
			if (
				$method->getStartFilePos() <= $at->getStartFilePos()
				&& $method->getEndFilePos() >= $at->getEndFilePos()
			) {
				return $method;
			}
		}

		return null; // @codeCoverageIgnore a method reflection has no body only for a hook, which the file declares
	}

	private static function writes(Node $node, string $variable): bool
	{
		if (!self::isAssignment($node)) {
			return false;
		}

		$target = $node instanceof Foreach_ ? $node->valueVar : $node->var;
		while ($target instanceof ArrayDimFetch) {
			$target = $target->var;
		}

		return (new NodeFinder())->findFirst(
			$target,
			static fn (Node $written): bool => $written instanceof Variable && $written->name === $variable,
		) !== null;
	}

	/**
	 * @phpstan-assert-if-true Assign|AssignRef|Coalesce|Foreach_ $node
	 */
	private static function isAssignment(Node $node): bool
	{
		return $node instanceof Assign
			|| $node instanceof AssignRef
			|| $node instanceof Coalesce
			|| $node instanceof Foreach_;
	}

	/**
	 * The node of the body at the place of a node of another parse of the file, the node itself where there is none.
	 *
	 * @param ClassMethod|Function_ $body
	 */
	private static function sameIn(FunctionLike $body, Node $at): Node
	{
		return (new NodeFinder())->findFirst(
			$body->getStmts() ?? [],
			static fn (Node $node): bool => $node->getStartFilePos() === $at->getStartFilePos()
				&& $node->getEndFilePos() === $at->getEndFilePos()
				&& $node->getType() === $at->getType(),
		) ?? $at;
	}

	/**
	 * The expressions one of which an expression's value or an item of it is.
	 *
	 * @return list<Expr>
	 */
	private static function alternatives(Expr $expr): array
	{
		if ($expr instanceof Ternary) {
			return [...self::alternatives($expr->if ?? $expr->cond), ...self::alternatives($expr->else)];
		}

		if ($expr instanceof BinaryCoalesce) {
			return [...self::alternatives($expr->left), ...self::alternatives($expr->right)];
		}

		if ($expr instanceof Assign) {
			return self::alternatives($expr->expr);
		}

		$alternatives = [];
		if ($expr instanceof Array_) {
			foreach ($expr->items as $item) {
				$alternatives = [...$alternatives, ...self::alternatives($item->value)];
			}

			return $alternatives;
		}

		if ($expr instanceof Match_) {
			foreach ($expr->arms as $arm) {
				$alternatives = [...$alternatives, ...self::alternatives($arm->body)];
			}

			return $alternatives;
		}

		return [$expr];
	}

	/**
	 * @return array{ClassMethod|Function_, string}|null the method or function the scope is in, and its file
	 */
	private function bodyAt(Scope $scope): ?array
	{
		$function = $scope->getFunction();
		if ($function instanceof MethodReflection) {
			$class = $scope->isInClass() ? $scope->getClassReflection()->getNativeReflection() : null;
			$native = $class !== null && $class->hasMethod($function->getName())
				? $class->getMethod(
					$function->getName(),
				)
				: null;
			$file = $native === null ? false : $native->getFileName();
			$line = $native === null ? false : $native->getStartLine();
			$node = $native === null || $file === false || $line === false
				? null
				: $this->summaries->methodNode(
					$file,
					$line,
					$native->getName(),
					$native->getDeclaringClass()->getName(),
				);
		} else {
			$file = $scope->getFile();
			$node = $function === null ? null : $this->summaries->functionNode($file, $function->getName());
		}

		return $node === null || $file === false ? null : [$node, $file];
	}

	/**
	 * With a scope, a trace of a closed project rules out the overrides its class hierarchy rules out
	 * (Hierarchy\Finality) and the scope's file depends on the class hierarchy values that rests on.
	 */
	public function trace(
		?ClassReflection $class,
		FunctionLike $node,
		string $file,
		?Scope $scope = null
	): AttachmentTrace
	{
		$finality = $scope !== null ? $this->finality : null;
		$key = ($class === null ? '' : $class->getName()) . "\0" . $file . "\0" . $node->getStartFilePos()
			. ($finality !== null ? "\0closed" : '');
		$trace = $this->traces[$key] ?? $this->compute($class, $node, $file, $key, $finality);
		if ($scope instanceof DependencyTracker) {
			foreach ($trace->getValueDependencies() as [$extension, $value]) {
				// @phpstan-ignore argument.type (a class-string of Finality::dependency())
				$scope->trackValueDependency($extension, $value);
			}
		}

		return $trace;
	}

	private function compute(
		?ClassReflection $class,
		FunctionLike $node,
		string $file,
		string $key,
		?Finality $finality
	): AttachmentTrace
	{
		$this->questions->computing('attachment trace');
		$entryClass = $class ?? Composer::freeClass($this->reflectionProvider);
		$method = $node instanceof ClassMethod && $class !== null ? $this->method($class, $node, $file) : null;
		$entryFile = $method === null ? $file : (string) $method->getFileName();
		$hooks = new AttachmentTraceHooks(
			$this->reflectionProvider,
			$this->nette,
			$this->calls,
			$this->boundary,
			$this->summaries,
			$entryFile,
			$node->getStartFilePos(),
			self::statementsOfCalls(
				$node->getStmts() ?? ($node instanceof ArrowFunction ? [new Expression($node->expr)] : []),
			),
			$finality,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$entryClass,
		);
		$initial = [new PathState([], AttachmentTraceState::initial())];

		if ($method !== null) {
			$composer->invoke($method, $initial);
		} elseif ($node instanceof Function_) {
			$composer->invokeFunction(DeclaredNames::ofFunction($node), $file, $node, $initial);
		} elseif ($node instanceof Closure || $node instanceof ArrowFunction) {
			$composer->invokeClosure($node, $entryClass, $file, $initial);
		}

		return $this->traces[$key] = new AttachmentTrace(
			$hooks->getVerdicts(),
			array_values(array_unique([...$composer->getReadFiles(), ...$hooks->getReadFiles()])),
			$hooks->getReads(),
			$hooks->getClones(),
			$hooks->getValueDependencies(),
			$hooks->getClosedTips(),
			new RefusedArms($node, $hooks->getOutcomes()),
			$hooks->getDeferred(),
		);
	}

	/**
	 * The construction of an object of the class by `new` with no argument, traced as a script followed by a clone: the
	 * forms the clone copies, what the construction runs, whether the object escapes.
	 */
	public function construction(ClassReflection $class, ?Scope $scope = null): AttachmentConstruction
	{
		$name = $class->getName();
		$finality = $scope !== null ? $this->finality : null;
		$key = $name . ($finality !== null ? "\0closed" : '');
		$construction = $this->constructions[$key] ?? $this->constructed($class, $key, $finality);
		if ($scope instanceof DependencyTracker) {
			foreach ($construction->getValueDependencies() as [$extension, $value]) {
				// @phpstan-ignore argument.type (a class-string of Finality::dependency())
				$scope->trackValueDependency($extension, $value);
			}
		}

		return $construction;
	}

	private function constructed(ClassReflection $class, string $key, ?Finality $finality): AttachmentConstruction
	{
		$name = $class->getName();

		$this->questions->computing('construction trace');
		$file = "\0construction:" . $name;
		$clone = new Expr\Clone_(new Variable('constructed'));
		$after = new Expression(new Variable('constructed'));
		$main = new Function_(new Identifier('{construction}'), [
			'stmts' => [
				new Expression(new Expr\Assign(
					new Variable('constructed'),
					new Expr\New_(new Node\Name\FullyQualified($name)),
				)),
				$after,
				new Expression($clone),
			],
		]);
		$hooks = new AttachmentTraceHooks(
			$this->reflectionProvider,
			$this->nette,
			$this->calls,
			$this->boundary,
			$this->summaries,
			$file,
			$main->getStartFilePos(),
			[],
			$finality,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			Composer::freeClass($this->reflectionProvider),
		);
		$observer = new ConstructionObserver($after, 'constructed', $hooks);
		$composer->observe($observer);
		$this->scripts[$key] = $main;
		$composer->invokeScript($main, $file, $file, [new PathState([], AttachmentTraceState::initial())]);
		$composer->observe(null);
		$readFiles = [];
		foreach ($composer->getReadFiles() as $read) {
			if ($read !== $file) {
				$readFiles[] = $read;
			}
		}

		return $this->constructions[$key] = new AttachmentConstruction(
			$hooks->getClones()[AttachmentTrace::cloneKey($clone)] ?? null,
			$observer->getReached(),
			$observer->hasEscaped(),
			$readFiles,
			$hooks->getValueDependencies(),
		);
	}

	/**
	 * Whether an object of the class ran its constructor as written: a final class, or in a closed project one no
	 * scanned subclass extends and no counted test double replaces; the scope's file depends on the answer.
	 */
	public function constructedAsWritten(ClassReflection $class, Scope $scope): bool
	{
		if ($class->isAnonymous() || $class->isEnum()) {
			return false;
		}

		return $class->isFinalByKeyword()
			|| (
				$this->finality !== null
				&& $this->finality->isClosedProject()
				&& $this->finality->ofClass($class, $scope->getFile(), $scope)->isFinal()
			);
	}

	/**
	 * The classes an object of the class is exactly one of, each constructed as written.
	 *
	 * @return non-empty-list<ClassReflection>|null the class itself where it is constructedAsWritten(); in a closed
	 *   project an extended class with its concrete scanned subclasses, where each runs the class's constructor and no
	 *   counted test double may skip it; null otherwise (an anonymous subclass has no name)
	 */
	public function constructedClasses(ClassReflection $class, Scope $scope): ?array
	{
		if ($this->constructedAsWritten($class, $scope)) {
			return [$class];
		}

		$answer = $this->finality === null
			|| !$this->finality->isClosedProject()
			|| $class->isAnonymous()
			|| $class->isEnum()
			? null
			: $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
		if (
			$answer === null
			|| $answer->getConstructorSkippers() !== []
			|| (
				$answer->countsTests()
				&& ($answer->getConstructorSkippingDoubles() !== [] || $answer->getUnknownDoubles() !== [])
			)
		) {
			return null;
		}

		$classes = $class->isAbstract() || $class->isInterface() ? [] : [$class];
		foreach ($answer->getConcreteSubclasses() as $subclass) {
			if ($subclass['name'] === 'class@anonymous' || !$this->reflectionProvider->hasClass($subclass['name'])) {
				return null;
			}

			$classes[] = $this->reflectionProvider->getClass($subclass['name']);
		}

		return $classes === [] ? null : $classes;
	}

	/**
	 * The concrete scanned subclasses of the class: all of them, or those declaring one of the methods themselves or
	 * through a class between, or using a trait the index does not read; the caller tracks the class's hierarchy.
	 *
	 * @param list<string>|null $methods lowercase method names, null for every subclass
	 * @return array{list<string>, bool}|null the named ones sorted and whether an anonymous one is among them; null
	 *   where the index does not answer
	 */
	public function concreteSubclassesOf(ClassReflection $class, ?array $methods): ?array
	{
		$universe = $this->universe ??= new SubclassUniverse($this->finality, $this->summaries);

		return $methods === null
			? $universe->concreteSubclassesOf($class)
			: $universe->changingSubclassesOf($class, $methods);
	}

	/**
	 * The closed project's assumption constructedClasses() rests on for the class (no class extends it, or each of its
	 * subclasses runs its constructor); null where it rests on none, a final class.
	 */
	public function constructionTip(ClassReflection $class, Scope $scope): ?string
	{
		if ($class->isFinalByKeyword() || $this->finality === null || !$this->finality->isClosedProject()) {
			return null;
		}

		$answer = $this->finality->ofClass($class, $scope->getFile(), $scope);

		return $answer->isFinal()
			? $answer->getTip()
			: sprintf('Closed project: every subclass of %s runs its constructor.', $class->getName());
	}

	/**
	 * The body of a method of the class, as the method summaries read it.
	 */
	public function methodNode(ReflectionMethod $method): ?ClassMethod
	{
		$file = $method->getFileName();
		$line = $method->getStartLine();

		return $file === false || $line === false
			? null
			: $this->summaries->methodNode(
				$file,
				$line,
				CallResolver::bodyName($method),
				$method->getDeclaringClass()->getName(),
			);
	}

	/**
	 * The method of the class whose body is the node: under its own name, a trait's alias, in the file holding it.
	 */
	private function method(ClassReflection $class, ClassMethod $node, string $file): ?ReflectionMethod
	{
		$real = realpath($file);
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$methodFile = $method->getFileName();
			if (
				$methodFile !== false
				&& ($methodFile === $file || realpath($methodFile) === $real)
				&& $method->getStartLine() === $node->getStartLine()
				&& strtolower(CallResolver::bodyName($method)) === $node->name->toLowerString()
			) {
				return $method;
			}
		}

		return null;
	}

	/**
	 * @param array<mixed> $nodes
	 * @return list<Expr\CallLike|Expr\PropertyFetch>
	 */
	private static function calls(array $nodes): array
	{
		$calls = [];
		foreach ($nodes as $node) {
			if (!$node instanceof Node) {
				continue;
			}

			if ($node instanceof FunctionLike && !$node instanceof Closure && !$node instanceof ArrowFunction) {
				continue;
			}

			if ($node instanceof Stmt\ClassLike) {
				continue;
			}

			if ($node instanceof Expr\CallLike || $node instanceof Expr\PropertyFetch) {
				$calls[] = $node;
			}

			if ($node instanceof Closure || $node instanceof ArrowFunction) {
				continue;
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				foreach (self::calls(is_array($sub) ? $sub : [$sub]) as $call) {
					$calls[] = $call;
				}
			}
		}

		return $calls;
	}

	/**
	 * The statement each call of the body belongs to, as the tracing core reads it: a condition or a loop header is a
	 * statement of its own.
	 *
	 * @param array<Stmt> $stmts
	 * @return array<int, Stmt>
	 */
	private static function statementsOfCalls(array $stmts): array
	{
		$map = [];
		foreach ($stmts as $stmt) {
			foreach (self::evaluatedOf($stmt) as [$evaluated, $inner]) {
				foreach (self::calls([$evaluated instanceof Expression ? $evaluated->expr : $evaluated]) as $call) {
					$map[$call->getStartFilePos()] = $evaluated;
				}

				$map += self::statementsOfCalls($inner);
			}
		}

		return $map;
	}

	/**
	 * @return list<array{Stmt, array<Stmt>}>
	 */
	private static function evaluatedOf(Stmt $stmt): array
	{
		if ($stmt instanceof Stmt\If_) {
			$parts = [[new Expression($stmt->cond), $stmt->stmts]];
			foreach ($stmt->elseifs as $elseif) {
				$parts[] = [new Expression($elseif->cond), $elseif->stmts];
			}

			if ($stmt->else !== null) {
				$parts[] = [new Stmt\Nop(), $stmt->else->stmts];
			}

			return $parts;
		}

		if ($stmt instanceof Stmt\While_ || $stmt instanceof Stmt\Do_) {
			return [[new Expression($stmt->cond), $stmt->stmts]];
		}

		if ($stmt instanceof Stmt\Foreach_) {
			return [[new Expression($stmt->expr), $stmt->stmts]];
		}

		if ($stmt instanceof Stmt\For_) {
			$parts = [];
			foreach ([...$stmt->init, ...$stmt->cond, ...$stmt->loop] as $expr) {
				$parts[] = [new Expression($expr), []];
			}

			$parts[] = [new Stmt\Nop(), $stmt->stmts];

			return $parts;
		}

		if ($stmt instanceof Stmt\Switch_) {
			$parts = [[new Expression($stmt->cond), []]];
			foreach ($stmt->cases as $case) {
				$parts[] = [$case->cond === null ? new Stmt\Nop() : new Expression($case->cond), $case->stmts];
			}

			return $parts;
		}

		if ($stmt instanceof Stmt\TryCatch) {
			$parts = [[new Stmt\Nop(), $stmt->stmts]];
			foreach ($stmt->catches as $catch) {
				$parts[] = [new Stmt\Nop(), $catch->stmts];
			}

			if ($stmt->finally !== null) {
				$parts[] = [new Stmt\Nop(), $stmt->finally->stmts];
			}

			return $parts;
		}

		if ($stmt instanceof Stmt\Block) {
			return [[new Stmt\Nop(), $stmt->stmts]];
		}

		if ($stmt instanceof Stmt\Declare_) {
			return [[new Stmt\Nop(), $stmt->stmts ?? []]];
		}

		if ($stmt instanceof Stmt\Function_ || $stmt instanceof Stmt\ClassLike) {
			return [];
		}

		return [[$stmt, []]];
	}

}
