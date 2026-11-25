<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Analyzer\AnalyzerStackFactory;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\NetteEffectiveControlValueTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Tracing\Compose\Composer;
use OriPhpstan\Nette\Tracing\Compose\Flow;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\PathState;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Ir\CallSite;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use function array_merge;
use function array_values;
use function count;
use function implode;
use function in_array;
use function lcfirst;
use function sort;
use function strncmp;
use function substr;

/**
 * The form shapes traced per class, as the component tree is (TracedComponentChildren): an object of the owner class
 * runs its constructor, then a read of the path as the component model runs it, on the forms domain (FormsTraceHooks),
 * and the form the path holds is projected into a FormShape (FormShapeProjection). A handler's form is the form of each
 * factory of the class registering the method for one of the form's events. Answers are kept for the process, with the
 * first-party files they were read from; a question re-entering itself has no answer. Forms\Shapes\ShapeSelection asks
 * it for every form read and takes the answer where it is more precise than the old engine's.
 */
final class TracedFormShapes implements FormShapes
{

	private const FORM_EVENTS = ['onSuccess', 'onSubmit', 'onError', 'onValidate'];

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private NetteModel $nette;

	private ControlAnnotationValueTypeReader $catalog;

	private FormShapeCache $cache;

	private Parser $parser;

	private ?FieldValues $values = null;

	/** @var array<string, array{FormsTraceState, FormsTraceHooks, list<string>}|false> */
	private array $traces = [];

	/** @var array<string, ShapeAnswer|false> */
	private array $answers = [];

	/** @var array<string, true> */
	private array $resolving = [];

	/**
	 * @param list<string> $firstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		ControlAnnotationValueTypeReader $catalog,
		FormShapeCache $cache,
		Parser $parser,
		array $firstPartyPaths,
		array $earlyTerminatingMethodCalls = []
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->catalog = $catalog;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->calls = new CallResolver();
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->nette = new NetteModel($earlyTerminatingMethodCalls);
	}

	public function shapeOf(string $ownerClass, string $path): ?ShapeAnswer
	{
		$key = $ownerClass . "\0" . $path;
		if (isset($this->answers[$key])) {
			return $this->answers[$key] === false ? null : $this->answers[$key];
		}

		if (isset($this->resolving[$key])) {
			return null;
		}

		$this->resolving[$key] = true;
		try {
			$answer = $this->compute($ownerClass, $path);
		} finally {
			unset($this->resolving[$key]);
		}

		$this->answers[$key] = $answer ?? false;

		return $answer;
	}

	// The form each method of the class appending the method to one of the form's events (`[$this, 'm']`,
	// `$this->m(...)`) holds there once it returns, joined: a method that is no component factory hands the form on, so
	// what code it reaches later adds is not read (REGISTERED_OUTSIDE_FACTORY, a name reason).
	public function handlerParam(string $class, string $method, int $index): ?ShapeAnswer
	{
		if ($index !== 0 || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if ($reflection->isAbstract()) {
			return null;
		}

		$shape = null;
		$files = [];
		foreach ($this->registering($reflection, $method) as $registering) {
			$factory = strncmp($registering->getName(), 'createComponent', 15) === 0 && $reflection->is(
				IContainer::class,
			)
				? lcfirst(substr($registering->getName(), 15))
				: null;
			$trace = $factory !== null && ComponentPath::isValidSegment($factory)
				? $this->trace($reflection, [$factory])
				: $this->traceMethod($reflection, $registering);
			if ($trace === null) {
				continue;
			}

			[$state, $hooks, $read] = $trace;
			$registered = [];
			foreach ($state->getRecords() as $id => $record) {
				foreach ($record->getHandlers() as $event => $handlers) {
					if (in_array($event, self::FORM_EVENTS, true) && isset($handlers[$method])) {
						$registered[$id] = true;
					}
				}
			}

			if ($registered === []) {
				continue;
			}

			$unknown = isset($registered[ValueId::UNKNOWN]);
			unset($registered[ValueId::UNKNOWN]);
			$form = $registered === []
				? FormShape::empty(null)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN)
				: $this->projection($hooks)->project($state, $registered, $reflection->getName());
			if ($unknown && $registered !== []) {
				$form = $form->joinBranch(
					FormShape::empty($form->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
				);
			}

			if ($factory === null) {
				$form = $form->withNameReason(UnknownReason::REGISTERED_OUTSIDE_FACTORY);
			}

			$shape = $shape === null ? $form : $shape->merge($form);
			$files = array_merge($files, $read);
		}

		return $shape === null ? null : new ShapeAnswer($shape, $this->firstParty($files));
	}

	/**
	 * @return list<ReflectionMethod>
	 */
	private function registering(ClassReflection $class, string $handler): array
	{
		$methods = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$file = $method->getFileName();
			$line = $method->getStartLine();
			if ($method->isAbstract() || $file === false || $line === false || !$this->boundary->isFirstParty($file)) {
				continue;
			}

			$node = $this->summaries->methodNode($file, $line, $method->getName());
			if ($node === null) {
				continue;
			}

			$names = (new NodeFinder())->findFirst(
				$node->stmts ?? [],
				static function (Node $inner) use ($handler): bool {
					if ($inner instanceof Array_ && count($inner->items) === 2) {
						return $inner->items[1]->value instanceof String_ && $inner->items[1]->value->value === $handler;
					}

					return $inner instanceof MethodCall
						&& $inner->isFirstClassCallable()
						&& $inner->name instanceof Identifier
						&& $inner->name->toString() === $handler;
				},
			);
			if ($names !== null) {
				$methods[] = $method;
			}
		}

		return $methods;
	}

	/**
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>}|null
	 */
	private function traceMethod(ClassReflection $class, ReflectionMethod $method): ?array
	{
		$key = $class->getName() . "\0::" . $method->getName();
		if (isset($this->traces[$key])) {
			return $this->traces[$key] === false ? null : $this->traces[$key];
		}

		$hooks = new FormsTraceHooks($this->reflectionProvider, $this->nette, $this->catalog);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$flow = $composer->invoke(
			$method,
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
		);
		$joined = self::joined(array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN)));
		$this->traces[$key] = $joined === null
			? false
			: [$joined, $hooks, [...$composer->getReadFiles(), ...$hooks->getReadFiles()]];

		return $this->traces[$key] === false ? null : $this->traces[$key];
	}

	/**
	 * @param list<PathState> $states
	 */
	private static function joined(array $states): ?FormsTraceState
	{
		$joined = null;
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		return $joined;
	}

	private function compute(string $ownerClass, string $path): ?ShapeAnswer
	{
		if (!$this->reflectionProvider->hasClass($ownerClass)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($ownerClass);
		$segments = $path === '' ? [] : ComponentPath::split($path);
		foreach ($segments as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return null;
			}
		}

		// An abstract class is traced through its concrete subclasses: the hook methods it calls on itself have no body.
		if (!$class->is(IContainer::class) || $class->isAbstract()) {
			return null;
		}

		$trace = $this->trace($class, $segments);
		if ($trace === null) {
			return null;
		}

		[$state, $hooks, $read] = $trace;
		$tree = $state->getComponentTree();
		$ids = [ValueId::ENTRY => true];
		foreach ($segments as $segment) {
			$next = [];
			foreach ($ids as $id => $_) {
				$next += $tree->held($id, $segment);
			}

			$ids = $next;
		}

		$forms = [];
		$unknown = false;
		foreach ($ids as $id => $_) {
			if ($id === ValueId::ENTRY ? $class->is(Container::class) : (
				ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)
			)) {
				$forms[$id] = true;
			} elseif (!ValueId::isAllocation($id)) {
				$unknown = true;
			}
		}

		if ($forms === []) {
			return null;
		}

		$shape = $this->projection($hooks)->project($state, $forms, $class->getName());

		return new ShapeAnswer(
			$unknown
				? $shape->joinBranch(
					FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
				)
				: $shape,
			$this->firstParty($read),
		);
	}

	/**
	 * @param list<string> $segments
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>}|null
	 */
	private function trace(ClassReflection $class, array $segments): ?array
	{
		$key = $class->getName() . "\0" . implode('-', $segments);
		if (isset($this->traces[$key])) {
			return $this->traces[$key] === false ? null : $this->traces[$key];
		}

		$hooks = new FormsTraceHooks($this->reflectionProvider, $this->nette, $this->catalog);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$states = [new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))];
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor !== null) {
			$flow = $composer->invoke($constructor, $states);
			$states = array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
		}

		$later = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$later[] = $state->withDomain($domain->withComponentTree(
					$domain->getComponentTree()->withOpened(ValueId::ENTRY, ComponentTreeState::LATER),
				));
			}
		}

		$program = [];
		$read = new Variable('this');
		foreach ($segments as $segment) {
			$read = new MethodCall(
				$read,
				new Identifier('getComponent'),
				[new Arg(new String_($segment)), new Arg(new ConstFetch(new Name('false')))],
			);
			$program[] = new CallSite($read);
		}

		$frame = new Frame($class, $class, 'entry', '', 'entry', new ClassMethod('entry'));
		$joined = null;
		foreach ($composer->program($program, $frame, $later)->states(Flow::NEXT) as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		$files = [...$composer->getReadFiles(), ...$hooks->getReadFiles()];
		foreach (array_merge([$class], $class->getParents(), array_values($class->getTraits(true))) as $declaring) {
			$file = $declaring->getFileName();
			if ($file !== null) {
				$files[] = $file;
			}
		}

		$this->traces[$key] = $joined === null ? false : [$joined, $hooks, $files];

		return $this->traces[$key] === false ? null : $this->traces[$key];
	}

	private function isA(string $class, string $of): bool
	{
		return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->is($of);
	}

	private function projection(FormsTraceHooks $hooks): FormShapeProjection
	{
		$projection = null;
		$projection = new FormShapeProjection(
			$this->reflectionProvider,
			$this->catalog,
			$this->values(),
			function (string $replicator, string $name, string $parent) use ($hooks, &$projection): ?FormShape {
				return $this->row($hooks, $name, $parent, $projection);
			},
		);

		return $projection;
	}

	// A replicator's row: its row factory run on a container of the class it declares for its parameter (a form
	// container otherwise) that holds no child before.
	private function row(
		FormsTraceHooks $hooks,
		string $name,
		string $parent,
		?FormShapeProjection $projection
	): ?FormShape
	{
		$factory = $hooks->rowFactory($parent, $name);
		if ($factory === null || $projection === null) {
			return null;
		}

		[$closure, $lexical, $file] = $factory;
		$rowClass = Container::class;
		$param = $closure->params[0] ?? null;
		if (
			$param !== null
			&& $param->type instanceof Name
			&& $this->reflectionProvider->hasClass($param->type->toString())
		) {
			$declared = $this->reflectionProvider->getClass($param->type->toString());
			if ($declared->is(Container::class) && !$declared->is(Form::class) && !$declared->isInterface()) {
				$rowClass = $declared->getName();
			}
		}

		$row = $this->reflectionProvider->getClass($rowClass);
		$rowHooks = new FormsTraceHooks($this->reflectionProvider, $this->nette, $this->catalog);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$rowHooks,
			$row,
		);
		$flow = $composer->invokeClosure(
			$closure,
			$lexical,
			$file,
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
			null,
			[0 => [ValueId::ENTRY => true]],
		);
		$joined = null;
		foreach (array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN)) as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		return $joined === null ? null : $this->projection($rowHooks)->project(
			$joined,
			[ValueId::ENTRY => true],
			$row->getName(),
		);
	}

	private function values(): FieldValues
	{
		return $this->values ??= new FieldValues(
			$this->catalog,
			new NetteEffectiveControlValueTypeResolver(
				$this->catalog,
				AnalyzerStackFactory::buildCallees($this->catalog, $this->cache, $this->parser),
			),
			$this->reflectionProvider,
		);
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private function firstParty(array $files): array
	{
		$firstParty = [];
		foreach ($files as $file) {
			if ($this->boundary->isFirstParty($file)) {
				$firstParty[$file] = $file;
			}
		}

		$firstParty = array_values($firstParty);
		sort($firstParty);

		return $firstParty;
	}

}
