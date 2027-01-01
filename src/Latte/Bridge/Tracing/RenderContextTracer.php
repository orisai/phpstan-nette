<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Closure as PhpClosure;
use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Presenter as UiPresenter;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\AssignmentFact;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use OriPhpstan\Nette\Latte\Bridge\Callers\MethodCallIndex;
use OriPhpstan\Nette\Latte\Bridge\Callers\PossibleCallers;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderSiteFact;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Latte\Locator\TemplateLocators;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\SignalArm;
use OriPhpstan\Nette\NetteTracing\SignalWiring;
use OriPhpstan\Nette\NetteTracing\SmartObjectEvents;
use OriPhpstan\Nette\NetteTracing\WrittenMethods;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Ir\CallSite;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\FileTypeMapper;
use ReflectionMethod;
use function array_filter;
use function array_keys;
use function array_values;
use function assert;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_string;
use function ksort;
use function lcfirst;
use function ltrim;
use function preg_match;
use function serialize;
use function sort;
use function spl_object_id;
use function sprintf;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function usort;
use const SORT_STRING;

/**
 * The renders of a renderer, path by path, over its lifecycle or a script's top level and functions: every observed
 * render of a template object with what is registered on it at that moment.
 *
 * @phpstan-type ClassWide array{assignments: array<string, AssignmentFact>, filters: array<string, CallableFact>, functions: array<string, CallableFact>, openFilterSites: list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>, openFunctionSites: list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>, renderSites: list<RenderSiteFact>}
 * @phpstan-import-type Binding from TemplateEffects
 * @phpstan-import-type Assignment from RenderContextFact as DescribedAssignment
 * @phpstan-import-type Writes from RenderContextFact
 */
final class RenderContextTracer
{

	private const NO_CLASS_WIDE = [
		'assignments' => [],
		'filters' => [],
		'functions' => [],
		'openFilterSites' => [],
		'openFunctionSites' => [],
		'renderSites' => [],
	];

	private ReflectionProvider $reflectionProvider;

	private int $bodiesEntered = 0;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private TemplateRecognizer $recognizer;

	private NetteModel $nette;

	private AssignedValueTyper $typer;

	private ScopeValueTyper $valueTyper;

	private ?ValueDependencyLog $valueDependencies;

	private ?Finality $finality;

	private ?MethodCallIndex $callIndex;

	private ?PossibleCallers $possibleCallers;

	private ?GenericRenders $genericRenders;

	/** @var list<string> */
	private array $callerFiles = [];

	/** @var array<string, list<string>> */
	private array $uncalledRenders = [];

	private SmartObjectEvents $events;

	private SignalWiring $wiring;

	/** @var list<string> */
	private array $renderTargetOpeners = [];

	/** @var list<string> */
	private array $openedFiles = [];

	/** @var list<array{kind: string, path: string, view: string|null}> */
	private array $renderTargets = [];

	private TemplateLocators $locators;

	/** @var list<array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, error: string|null, variables: list<string>, inputs: list<string>}> */
	private array $located = [];

	/** @var list<Binding> */
	private array $bindings = [];

	/** @var ClassWide */
	private array $classWide = self::NO_CLASS_WIDE;

	/** @var list<RenderContextFact> */
	private array $endContexts = [];

	private bool $lifecycleTraced = false;

	/** @var list<array{ClassMethod, ClassReflection, string}> */
	private array $bodies = [];

	/** @var list<array{entry: string, sent: string|null, responded: string|null, respondedAt: string|null, rendered: bool, renders: list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>, fileSite: string|null, failed: bool, external: bool, creation: bool, everyAction: bool, sites: array<string, bool>}> */
	private array $lifecycleStates = [];

	/** @var array<string, array{kind: MutationFact::KIND_*|LatteTraceHooks::SITE_RENDER|LatteTraceHooks::SITE_ASSIGN|LatteTraceHooks::SITE_OWN_FILE, file: string, line: int, argument: string|null, target: array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null}> */
	private array $lifecycleSites = [];

	private FileReplacement $replacement;

	/**
	 * @param list<EventHandlerSource> $eventHandlerSources
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		CallResolver $calls,
		VendorBoundary $boundary,
		TemplateRecognizer $recognizer,
		NetteModel $nette,
		ScopeValueTyper $valueTyper,
		TemplateLocators $locators,
		?FileTypeMapper $fileTypeMapper = null,
		array $eventHandlerSources = [],
		?ValueDependencyLog $valueDependencies = null,
		?Finality $finality = null,
		?MethodCallIndex $callIndex = null,
		?TestCode $testCode = null,
		?GenericRenders $genericRenders = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->genericRenders = $genericRenders;
		$this->callIndex = $callIndex;
		$this->possibleCallers = $callIndex === null || $finality === null
			? null
			: new PossibleCallers($callIndex, $reflectionProvider, $finality, $boundary, $testCode);
		$this->finality = $finality;
		$this->valueDependencies = $valueDependencies;
		$this->valueTyper = $valueTyper;
		$this->locators = $locators;
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->calls = $calls;
		$this->boundary = $boundary;
		$this->recognizer = $recognizer;
		$this->nette = $nette;
		$this->events = new SmartObjectEvents($reflectionProvider, $summaries, $boundary, $eventHandlerSources);
		$this->wiring = new SignalWiring($reflectionProvider, $summaries, $boundary);
		$this->typer = new AssignedValueTyper(
			$reflectionProvider,
			$recognizer,
			$calls,
			static fn (string $file): bool => $boundary->isFirstParty($file),
			$summaries,
			$fileTypeMapper,
		);
	}

	private function recordValueDependencies(LatteTraceHooks $hooks, HierarchyOverrides $overrides): void
	{
		if ($this->valueDependencies !== null) {
			$this->valueDependencies->record($hooks->getValueDependencies());
			$this->valueDependencies->recordCurrent($overrides->getValueDependencies());
		}
	}

	/**
	 * Forgets what the traces kept of the summaries' nodes, with the summaries.
	 */
	public function release(): void
	{
		$this->bodies = [];
		$this->typer->release();
		$this->events->release();
		$this->summaries->release();
	}

	/**
	 * A script's ways: its top-level statements under the label, and each function it declares that they do not call,
	 * entered from outside.
	 *
	 * @param list<array{string, Function_}> $functions
	 * @param PhpClosure(string): string $relativize
	 * @param list<string> $readSet
	 * @return list<RenderContextFact>
	 */
	public function contextsForScript(
		string $file,
		string $label,
		?Function_ $main,
		array $functions,
		PhpClosure $relativize,
		array &$readSet
	): array
	{
		$this->renderTargetOpeners = [];
		$this->openedFiles = [];
		$this->renderTargets = [];
		$this->classWide = self::NO_CLASS_WIDE;
		$this->endContexts = [];
		$this->lifecycleTraced = false;
		$this->lifecycleStates = [];
		$this->bodies = [];
		$this->lifecycleSites = [];
		$this->uncalledRenders = [];
		$free = Composer::freeClass($this->reflectionProvider);
		$effects = $this->effects();
		$overrides = new HierarchyOverrides($this->finality, $this->boundary);
		$hooks = new LatteTraceHooks(
			$effects,
			$this->nette,
			null,
			$this->events,
			new ComponentTreeModel($this->reflectionProvider, $overrides),
			$overrides,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$free,
		);
		$initial = new PathState(
			[LatteTraceHooks::VAR_FILE => null],
			new TemplateTraceState([TemplateTraceState::OWN => TemplateRegistry::empty()], TemplateRegistry::empty()),
		);

		$contexts = [];
		if ($main !== null) {
			$flow = $composer->invokeScript($main, $file, $label, [$initial->withVar(NetteModel::VAR_ENTRY, $label)]);
			foreach (self::observations(self::flowStates($flow)) as $observation) {
				$contexts[] = [$observation, $label];
			}
		}

		$this->bodiesEntered += $composer->getBodiesEntered();
		$entered = $composer->getEntered();
		foreach ($functions as [$name, $node]) {
			if (isset($entered[Composer::functionKey($name)])) {
				continue;
			}

			$entry = $name . '()';
			$flow = $composer->invokeFunction($name, $file, $node, [$initial->withVar(NetteModel::VAR_ENTRY, $entry)]);
			foreach (self::observations(self::flowStates($flow)) as $observation) {
				$contexts[] = [$observation, $entry];
			}
		}

		foreach ($composer->getReadFiles() as $read) {
			$readSet[] = $read;
		}

		foreach ($hooks->getReadSet() as $read) {
			$readSet[] = $read;
		}

		$this->recordValueDependencies($hooks, $overrides);

		$this->located = $effects->getLocated();
		$this->bindings = $effects->getBindings();

		return $this->facts($contexts, TemplateRegistry::empty(), $relativize, false, $effects, null);
	}

	/**
	 * Runs the Latte trace of the body holding a dumpTrace() call, with the dump attached: a method of a class from the
	 * template its createTemplate() builds, a function or a script from none.
	 *
	 * @return bool false when the body is not found
	 */
	public function traceForDump(Scope $scope, DumpedTrace $trace): bool
	{
		$file = $scope->getFile();
		$function = $scope->getFunction();
		$inClass = $function instanceof MethodReflection && $scope->isInClass();
		$class = $inClass ? $scope->getClassReflection() : Composer::freeClass($this->reflectionProvider);
		$native = $class->getNativeReflection();
		$createTemplate = $inClass && $native->hasMethod(TemplateRecognizer::CREATE_TEMPLATE_METHOD)
			? $native->getMethod(TemplateRecognizer::CREATE_TEMPLATE_METHOD)
			: null;
		$overrides = new HierarchyOverrides($this->finality, $this->boundary);
		$hooks = new LatteTraceHooks(
			$this->effects(),
			$this->nette,
			$createTemplate,
			$this->events,
			new ComponentTreeModel($this->reflectionProvider, $overrides),
			$overrides,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);

		if ($inClass) {
			$creation = TemplateRegistry::empty();
			if ($createTemplate !== null) {
				$flow = $composer->invoke($createTemplate, [
					new PathState([], new TemplateTraceState(
						[TemplateTraceState::CREATED => TemplateRegistry::empty()],
						TemplateRegistry::empty(),
					)),
				]);
				$creation = self::created($flow, $class) ?? $creation;
			}

			$creation = $this->withPromoted($creation, $class);
			$method = $native->getMethod($function->getName());
			$states = $trace->paths([
				self::initial($creation, LatteTraceHooks::initialFile($creation))
					->withVar(NetteModel::VAR_ENTRY, $method->getName())
					->withVar(
						NetteModel::VAR_PHASE,
						$class->is(UiPresenter::class)
							? Lifecycle::presenterPhaseOf($method->getName())
							: Lifecycle::PHASE_EXTERNAL,
					),
			]);
			$trace->attach($composer, $hooks);
			$composer->invoke($method, $states);

			return true;
		}

		$node = $function === null
			? $this->summaries->scriptNode($file)
			: $this->summaries->functionNode($file, $function->getName());
		if ($node === null) {
			return false; // @codeCoverageIgnore a body holding an analysed call is first-party and parsed
		}

		$entry = $function === null ? $file : $function->getName() . '()';
		$initial = new PathState(
			[LatteTraceHooks::VAR_FILE => null],
			new TemplateTraceState([TemplateTraceState::OWN => TemplateRegistry::empty()], TemplateRegistry::empty()),
		);
		$states = $trace->paths([$initial->withVar(NetteModel::VAR_ENTRY, $entry)]);
		$trace->attach($composer, $hooks);
		if ($function === null) {
			$composer->invokeScript($node, $file, $file, $states);
		} else {
			$composer->invokeFunction($function->getName(), $file, $node, $states);
		}

		return true;
	}

	/**
	 * What every template createTemplate() returns starts with, joined over the paths returning from it: one leaving it
	 * by a throw or an abort creates none.
	 */
	private static function created(Flow $flow, ClassReflection $class): ?TemplateRegistry
	{
		$joined = null;
		foreach ($flow->states(Flow::NEXT) as $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof TemplateTraceState) {
				continue; // @codeCoverageIgnore every state of a template trace holds a TemplateTraceState
			}

			$registry = $domain->registry(TemplateTraceState::CREATED);
			$joined = $joined === null
				? $registry
				: $joined->joinedWith(
					$registry,
					'conditionally in ' . $class->getName() . '::createTemplate()',
				);
		}

		return $joined;
	}

	private function withPromoted(TemplateRegistry $creation, ClassReflection $class): TemplateRegistry
	{
		$promoted = $this->promotedTemplate($class);

		return $promoted === null ? $creation : LatteTraceHooks::replaced($creation, $promoted);
	}

	private static function initial(TemplateRegistry $creation, ?string $file): PathState
	{
		return new PathState(
			[LatteTraceHooks::VAR_FILE => $file],
			new TemplateTraceState(
				[TemplateTraceState::OWN => $creation, TemplateTraceState::ANYWHERE => $creation],
				$creation,
			),
		);
	}

	/**
	 * @return list<PathState>
	 */
	private static function flowStates(Flow $flow): array
	{
		$states = [];
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $state) {
				$states[] = $state;
			}
		}

		return $states;
	}

	private function effects(): TemplateEffects
	{
		return new TemplateEffects(
			$this->recognizer,
			$this->typer,
			$this->valueTyper,
			new TemplatePathResolver($this->reflectionProvider, $this->summaries, $this->calls, $this->replacement),
			$this->calls,
			$this->summaries,
			$this->reflectionProvider,
			$this->locators,
			$this->replacement,
		);
	}

	/**
	 * @param list<string> $actions
	 * @param PhpClosure(string): string $relativize
	 * @param list<string> $readSet
	 * @return list<RenderContextFact>
	 */
	public function contextsFor(
		ClassReflection $class,
		array $actions,
		PhpClosure $relativize,
		array &$readSet
	): array
	{
		$this->renderTargetOpeners = [];
		$this->openedFiles = [];
		$this->renderTargets = [];
		$this->classWide = self::NO_CLASS_WIDE;
		$this->endContexts = [];
		$this->lifecycleTraced = false;
		$this->lifecycleStates = [];
		$this->bodies = [];
		$this->lifecycleSites = [];
		$this->callerFiles = [];
		$this->uncalledRenders = [];
		[
			'methods' => $methods,
			'createTemplate' => $createTemplate,
			'effects' => $effects,
			'overrides' => $overrides,
			'hooks' => $hooks,
			'composer' => $composer,
			'created' => $created,
			'creation' => $creation,
			'initialFile' => $initialFile,
			'initial' => $initial,
			'signals' => $signals,
		] = $this->begin($class);
		$this->lifecycleStatesOf($created, [], true, TemplateRecognizer::CREATE_TEMPLATE_METHOD, true);
		$presenter = $class->is(UiPresenter::class);
		$anywhere = null;
		$failed = [];
		$entries = [];
		$uncalled = [];

		if ($presenter) {
			$final = Lifecycle::presenter(
				$composer,
				$initial,
				$actions === [] ? [Lifecycle::UNKNOWN_ACTION] : $actions,
				$signals,
				PhpClosure::fromCallable([$hooks, 'sendTemplate']),
				$failed,
			);
		} elseif ($class->is(UiControl::class)) {
			$final = Lifecycle::control($composer, $initial, self::renderMethods($methods), $signals, $failed);
		} else {
			$final = [];
			$anywhere = [];
			foreach ($this->publicMethods($methods, $class) as $method) {
				if (!$this->mayRun($method, $class)) {
					$uncalled[] = $method;

					continue;
				}

				$returned = [];
				foreach (Lifecycle::external(
					$composer,
					$initial,
					$method,
					$returned,
					Lifecycle::PHASE_EXTERNAL,
					$failed,
				) as $state) {
					$final[] = $state;
				}

				foreach ($returned as $state) {
					$anywhere[] = $state;
					$entries[] = [$method, $state];
				}
			}
		}

		$this->lifecycleTraced = $presenter && $actions !== [] && $final !== [];
		$this->lifecycleStatesOf($final, $failed, $anywhere !== null);
		$anywhere ??= self::rendering(self::withoutFailed($final, $failed));

		$contexts = [];
		foreach (self::observations($final) as $observation) {
			$contexts[] = [$observation, $this->label($class, $presenter, $observation)];
		}

		$external = TemplateRegistry::empty();
		$this->bodiesEntered += $composer->getBodiesEntered();
		$runs = [];
		foreach ($this->unreachedMethods($composer->getEntered(), $createTemplate, $class) as $method) {
			if (!$this->mayRun($method, $class)) {
				$uncalled[] = $method;

				continue;
			}

			$returned = [];
			$runFailed = [];
			$runs[] = [
				$method,
				Lifecycle::external(
					$composer,
					$initial->withVar(NetteModel::VAR_SENT, null),
					$method,
					$returned,
					$presenter ? Lifecycle::presenterPhaseOf($method->getName()) : Lifecycle::PHASE_EXTERNAL,
					$runFailed,
				),
				$returned,
				$runFailed,
			];
		}

		$called = $composer->getCalled();
		foreach ($runs as [$method, $states, $returned, $runFailed]) {
			if ($this->runsOnlyThroughItsCalls($method, $called)) {
				continue;
			}

			$this->lifecycleStatesOf(
				$states,
				$runFailed,
				true,
				null,
				false,
				$presenter && in_array(
					Lifecycle::presenterPhaseOf($method->getName()),
					[
						Lifecycle::PHASE_CHECK_REQUIREMENTS,
						Lifecycle::PHASE_STARTUP,
						Lifecycle::PHASE_BEFORE_RENDER,
						Lifecycle::PHASE_AFTER_RENDER,
						Lifecycle::PHASE_SHUTDOWN,
					],
					true,
				),
			);

			foreach ($returned as $state) {
				$anywhere[] = $state;
			}

			$reason = sprintf(
				'in %s::%s(), which no lifecycle path of %s calls',
				$method->getDeclaringClass()->getName(),
				$method->getName(),
				$class->getName(),
			);
			if (self::changesRenderTarget($states, $initialFile)) {
				$this->renderTargetOpeners[] = $method->getDeclaringClass()->getName() . '::' . $method->getName() . '()';
				foreach ($states as $state) {
					$file = $state->getVar(LatteTraceHooks::VAR_FILE);
					if ($file !== null && $file !== $initialFile && $file !== LatteTraceHooks::FILE_OPAQUE) {
						$this->openedFiles[] = $relativize($file);
					}
				}
			}

			foreach (self::observations($states) as $observation) {
				$contexts[] = [$observation, $method->getDeclaringClass()->getName() . '::' . $method->getName() . '()'];
			}

			foreach ($states as $state) {
				$domain = $state->getDomain();
				if ($domain instanceof TemplateTraceState) {
					$external = self::withExternal(
						$external,
						$domain->registry(TemplateTraceState::OWN),
						$creation,
						$reason,
					);
				}
			}
		}

		// A class without a lifecycle runs its public methods in any order, any number of times: what one registers on
		// the renderer's template another may render.
		foreach ($entries as [$method, $state]) {
			$domain = $state->getDomain();
			if ($domain instanceof TemplateTraceState) {
				$external = self::withExternal(
					$external,
					$domain->registry(TemplateTraceState::OWN),
					$creation,
					sprintf(
						'in %s::%s(), which a caller may run before',
						$method->getDeclaringClass()->getName(),
						$method->getName(),
					),
				);
			}
		}

		$replacements = $hooks->getReplacements();
		$replaced = $replacements === []
			? null
			: sprintf('before %s replaces the template, which a caller may run before', $replacements[0]);

		foreach ($composer->getReadFiles() as $file) {
			$readSet[] = $file;
		}

		foreach ($hooks->getReadSet() as $file) {
			$readSet[] = $file;
		}

		$this->recordValueDependencies($hooks, $overrides);

		$this->located = $effects->getLocated();
		$this->bindings = $effects->getBindings();
		$this->lifecycleSites = $hooks->getSites();
		$this->bodies = $hooks->getBodies();
		$this->classWide = $this->classWide($anywhere, $creation, $hooks);
		$this->endContexts = $this->endContexts($class, $presenter, $anywhere, $relativize);

		$facts = $this->facts($contexts, $external, $relativize, $presenter, $effects, $class, $replaced);
		$this->uncalledRenders = $this->uncalledRenders($class, $uncalled, $initial, $createTemplate, $relativize);
		foreach ($this->callerFiles as $file) {
			$readSet[] = $file;
		}

		return $facts;
	}

	/**
	 * Where the lifecycle paths of a presenter end for one action, traced on their own; the last traced class keeps
	 * its states.
	 *
	 * @return list<array{entry: string, sent: string|null, responded: string|null, respondedAt: string|null, rendered: bool, renders: list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>, fileSite: string|null, failed: bool, external: bool, creation: bool, everyAction: bool, sites: array<string, bool>}>
	 */
	public function actionEnds(ClassReflection $class, string $action): array
	{
		$kept = $this->lifecycleStates;
		$this->lifecycleStates = [];
		$begun = $this->begin($class);
		$hooks = $begun['hooks'];
		$composer = $begun['composer'];
		$failed = [];
		$final = Lifecycle::presenter(
			$composer,
			$begun['initial'],
			[$action],
			$begun['signals'],
			PhpClosure::fromCallable([$hooks, 'sendTemplate']),
			$failed,
		);
		$this->lifecycleStatesOf($final, $failed, false);
		$this->bodiesEntered += $composer->getBodiesEntered();
		$this->recordValueDependencies($hooks, $begun['overrides']);
		$ends = $this->lifecycleStates;
		$this->lifecycleStates = $kept;

		return $ends;
	}

	/**
	 * The trace of a class set up: its hooks and composer, the template its createTemplate() builds and the signals.
	 *
	 * @return array{methods: list<ReflectionMethod>, createTemplate: ReflectionMethod|null, effects: TemplateEffects, overrides: HierarchyOverrides, hooks: LatteTraceHooks, composer: Composer, created: list<PathState>, creation: TemplateRegistry, initialFile: string|null, initial: PathState, signals: list<SignalArm>}
	 */
	private function begin(ClassReflection $class): array
	{
		$native = $class->getNativeReflection();
		$methods = $native->getMethods();
		$createTemplate = $native->hasMethod(TemplateRecognizer::CREATE_TEMPLATE_METHOD)
			? $native->getMethod(TemplateRecognizer::CREATE_TEMPLATE_METHOD)
			: null;
		$effects = $this->effects();
		$overrides = new HierarchyOverrides($this->finality, $this->boundary);
		$hooks = new LatteTraceHooks(
			$effects,
			$this->nette,
			$createTemplate,
			$this->events,
			new ComponentTreeModel($this->reflectionProvider, $overrides),
			$overrides,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);

		$created = [];
		$creation = TemplateRegistry::empty();
		if ($createTemplate !== null) {
			$built = new TemplateTraceState(
				[TemplateTraceState::CREATED => TemplateRegistry::empty()],
				TemplateRegistry::empty(),
			);
			$flow = $composer->invoke($createTemplate, [new PathState([], $built)]);
			$created = $flow->states(Flow::NEXT);
			$creation = self::created($flow, $class) ?? $creation;
		}

		$creation = $this->withPromoted($creation, $class);
		$initialFile = LatteTraceHooks::initialFile($creation);
		$wired = $this->wiring->of($class);

		return [
			'methods' => $methods,
			'createTemplate' => $createTemplate,
			'effects' => $effects,
			'overrides' => $overrides,
			'hooks' => $hooks,
			'composer' => $composer,
			'created' => $created,
			'creation' => $creation,
			'initialFile' => $initialFile,
			'initial' => self::initial($creation, $initialFile),
			'signals' => $this->signalArms($composer, $methods, $wired['targets'], $wired['closures']),
		];
	}

	/**
	 * The templates the methods no call that may run enters would render, each with those methods, from a trace of its
	 * own, so the trace of the class does not see them run.
	 *
	 * @param list<ReflectionMethod> $methods
	 * @param PhpClosure(string): string $relativize
	 * @return array<string, list<string>>
	 */
	private function uncalledRenders(
		ClassReflection $class,
		array $methods,
		PathState $initial,
		?ReflectionMethod $createTemplate,
		PhpClosure $relativize
	): array
	{
		if ($methods === []) {
			return [];
		}

		$overrides = new HierarchyOverrides($this->finality, $this->boundary);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			new LatteTraceHooks(
				$this->effects(),
				$this->nette,
				$createTemplate,
				$this->events,
				new ComponentTreeModel($this->reflectionProvider, $overrides),
				$overrides,
			),
			$class,
		);
		$renders = [];
		foreach ($methods as $method) {
			$label = $method->getDeclaringClass()->getName() . '::' . $method->getName() . '()';
			$returned = [];
			$failed = [];
			$states = Lifecycle::external(
				$composer,
				$initial->withVar(NetteModel::VAR_SENT, null),
				$method,
				$returned,
				Lifecycle::PHASE_EXTERNAL,
				$failed,
			);
			foreach (self::observations($states) as $observation) {
				$file = $observation->getFile();
				$alternatives = $file !== null && TemplateFiles::isAlternatives($file);
				$files = $alternatives ? [] : [$file];
				foreach ($alternatives ? TemplateFiles::decode($file) : [] as $alternative) {
					$files[] = $alternative['kind'] === TemplatePathResolver::LITERAL ? $alternative['path'] : null;
				}

				foreach ($files as $path) {
					if ($path !== null && $path !== '') {
						$renders[$relativize($path)][$label] = true;
					}
				}
			}
		}

		$uncalled = [];
		foreach ($renders as $path => $labels) {
			$labels = array_keys($labels);
			sort($labels, SORT_STRING);
			$uncalled[$path] = $labels;
		}

		return $uncalled;
	}

	/**
	 * @return array<string, list<string>> the templates the methods of the last traced class no call that may run
	 *                                     enters would render, project-relative, with those methods
	 */
	public function getUncalledRenders(): array
	{
		return $this->uncalledRenders;
	}

	/**
	 * @param list<PathState> $states
	 * @param list<PathState> $failed
	 */
	private function lifecycleStatesOf(
		array $states,
		array $failed,
		bool $external,
		?string $entry = null,
		bool $creation = false,
		bool $everyAction = false
	): void
	{
		$ids = [];
		foreach ($failed as $state) {
			$ids[spl_object_id($state)] = true;
		}

		foreach ($states as $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof TemplateTraceState) {
				continue; // @codeCoverageIgnore every state of a template trace holds a TemplateTraceState
			}

			$this->lifecycleStates[] = [
				'entry' => $entry ?? (string) $state->getVar(NetteModel::VAR_ENTRY),
				'sent' => $state->getVar(NetteModel::VAR_SENT),
				'responded' => $state->getVar(NetteModel::VAR_RESPONDED),
				'respondedAt' => $state->getVar(NetteModel::VAR_RESPONDED_AT),
				'rendered' => self::rendersOwn($domain),
				'renders' => self::rendersOf($domain),
				'fileSite' => $state->getVar(LatteTraceHooks::VAR_FILE_SITE),
				'failed' => isset($ids[spl_object_id($state)]),
				'external' => $external,
				'creation' => $creation,
				'everyAction' => $everyAction,
				'sites' => $domain->getSites(),
			];
		}
	}

	/**
	 * @return list<array{ClassMethod, ClassReflection, string}> the methods of the last traced class its paths ran
	 */
	public function getBodies(): array
	{
		return $this->bodies;
	}

	/**
	 * Where each path of the last traced class ended: the way into the class it took, the view a presenter path sent,
	 * whether it failed, and the lifecycle sites it ran, true where every path joined into it ran them.
	 *
	 * @return list<array{entry: string, sent: string|null, responded: string|null, respondedAt: string|null, rendered: bool, renders: list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>, fileSite: string|null, failed: bool, external: bool, creation: bool, everyAction: bool, sites: array<string, bool>}>
	 */
	public function getLifecycleStates(): array
	{
		return $this->lifecycleStates;
	}

	/**
	 * How many times the traces of this tracer entered a body.
	 */
	public function getBodiesEntered(): int
	{
		return $this->bodiesEntered;
	}

	/**
	 * @return array<string, array{kind: MutationFact::KIND_*|LatteTraceHooks::SITE_RENDER|LatteTraceHooks::SITE_ASSIGN|LatteTraceHooks::SITE_OWN_FILE, file: string, line: int, argument: string|null, target: array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null}>
	 */
	public function getLifecycleSites(): array
	{
		return $this->lifecycleSites;
	}

	/**
	 * The renders a path ran: the file each rendered and, for the renderer's own template, the setFile() site that set it.
	 *
	 * @return list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>
	 */
	private static function rendersOf(TemplateTraceState $domain): array
	{
		$renders = [];
		foreach ($domain->getObservations() as $observation) {
			$renders[] = [
				'own' => $observation->getIdentity() === TemplateTraceState::OWN,
				'view' => $observation->getView(),
				'entry' => $observation->getEntry(),
				'file' => $observation->getFile(),
				'fileSite' => $observation->getFileSite(),
				'conventional' => $observation->isConventional(),
			];
		}

		return $renders;
	}

	private static function rendersOwn(TemplateTraceState $domain): bool
	{
		foreach ($domain->getObservations() as $observation) {
			if ($observation->getIdentity() === TemplateTraceState::OWN) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The paths that may render: all but the redirecting ones, a response the trace cannot tell from a template render
	 * included; every path when none sends a template.
	 *
	 * @param list<PathState> $states
	 * @return list<PathState>
	 */
	private static function rendering(array $states): array
	{
		$sending = [];
		foreach ($states as $state) {
			if (
				$state->getVar(NetteModel::VAR_SENT) !== null
				|| $state->getVar(NetteModel::VAR_RESPONDED) !== NetteModel::RESPONDED_REDIRECT
			) {
				$sending[] = $state;
			}
		}

		return $sending === [] ? $states : $sending;
	}

	/**
	 * @param list<PathState> $states
	 * @param list<PathState> $failed
	 * @return list<PathState>
	 */
	private static function withoutFailed(array $states, array $failed): array
	{
		$ids = [];
		foreach ($failed as $state) {
			$ids[spl_object_id($state)] = true;
		}

		$kept = [];
		foreach ($states as $state) {
			if (!isset($ids[spl_object_id($state)])) {
				$kept[] = $state;
			}
		}

		return $kept;
	}

	/**
	 * The template objects other than its own the renderer's paths hand on to be rendered outside the trace, as they
	 * are where the paths end: one per way into the class and file, the registrations of its paths joined.
	 *
	 * @param list<PathState> $states
	 * @param PhpClosure(string): string $relativize
	 * @return list<RenderContextFact>
	 */
	private function endContexts(ClassReflection $class, bool $presenter, array $states, PhpClosure $relativize): array
	{
		/** @var array<string, array{label: string, file: string|false, registry: TemplateRegistry}> $groups */
		$groups = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof TemplateTraceState) {
				continue; // @codeCoverageIgnore every state of a template trace holds a TemplateTraceState
			}

			$label = $this->endLabel($class, $presenter, $state);
			/** @var array<string, array{label: string, file: string|false, registry: TemplateRegistry}> $held */
			$held = [];
			foreach ($domain->getRegistries() as $identity => $registry) {
				if (
					in_array(
						$identity,
						[TemplateTraceState::OWN, TemplateTraceState::ANYWHERE, TemplateTraceState::CREATED],
						true,
					)
					|| TemplateEffects::isEngine($identity)
					|| !self::isHandedOn($registry)
				) {
					continue;
				}

				$file = $registry->getFile() ?? TemplateRegistry::FILE_OPAQUE;
				$key = serialize([$label, $file]);
				$held[$key] = isset($held[$key])
					? ['registry' => $held[$key]['registry']->orWith($registry)] + $held[$key]
					: ['label' => $label, 'file' => $file, 'registry' => $registry];
			}

			foreach ($held as $key => $entry) {
				$groups[$key] = isset($groups[$key])
					? ['registry' => $groups[$key]['registry']->joinedWith($entry['registry'], 'conditionally')]
						+ $groups[$key]
					: $entry;
			}
		}

		ksort($groups, SORT_STRING);
		$contexts = [];
		foreach ($groups as $entry) {
			$registry = $entry['registry'];
			$file = $entry['file'];
			$alternatives = [];
			if (is_string($file) && TemplateFiles::isAlternatives($file)) {
				foreach (TemplateFiles::decode($file) as $alternative) {
					$alternatives[] = [
						'kind' => $alternative['kind'],
						'path' => $alternative['path'] === '' ? '' : $relativize($alternative['path']),
					];
				}

				$file = TemplateRegistry::FILE_OPAQUE;
			}

			$contexts[] = new RenderContextFact(
				$entry['label'],
				null,
				is_string($file) ? $relativize($file) : null,
				false,
				$registry->getCallables(TemplateRegistry::FILTER),
				$registry->getCallables(TemplateRegistry::FUNCTION),
				array_values($registry->getOpenings()),
				[],
				[],
				$this->describedVariables($registry),
				[],
				$alternatives,
				false,
				$registry->getCallables(TemplateRegistry::TAG),
				[],
				false,
				null,
				[],
				null,
				null,
				null,
				null,
				$this->describedWrites($registry, $relativize),
			);
		}

		return $contexts;
	}

	private static function isHandedOn(TemplateRegistry $registry): bool
	{
		foreach ($registry->getOpenings() as $opening) {
			if (in_array(
				$opening['reason'],
				[CallableFact::OPEN_STORED, CallableFact::OPEN_UNREAD_CALL, CallableFact::OPEN_INCLUDE],
				true,
			)) {
				return true;
			}
		}

		return false;
	}

	private function endLabel(ClassReflection $class, bool $presenter, PathState $state): string
	{
		$entry = (string) $state->getVar(NetteModel::VAR_ENTRY);
		if ($presenter && $state->hasVar(NetteModel::VAR_ACTION)) {
			return self::actionLabel($class, $entry, $state->getVar(NetteModel::VAR_VIEW));
		}

		$native = $class->getNativeReflection();
		$declaring = $native->hasMethod($entry)
			? $native->getMethod($entry)->getDeclaringClass()->getName()
			: $class->getName();

		return $declaring . '::' . $entry . '()';
	}

	/**
	 * @return list<RenderContextFact> the template objects each way into the last traced class hands on at its end
	 */
	public function getEndContexts(): array
	{
		return $this->endContexts;
	}

	/**
	 * Whether the last traced class is a presenter whose lifecycle has paths: its own template is rendered only by the
	 * sends the trace observes, so a template no traced render reaches is rendered elsewhere if at all.
	 */
	public function isLifecycleTraced(): bool
	{
		return $this->lifecycleTraced;
	}

	/**
	 * What the class registers on its template objects wherever its paths do it: certain when every returning path of
	 * one way into the class's code does, maybe otherwise; the renderer's registrations where no render of it is seen.
	 *
	 * @param list<PathState> $states
	 * @return ClassWide
	 */
	private function classWide(array $states, TemplateRegistry $creation, LatteTraceHooks $hooks): array
	{
		$byEntry = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof TemplateTraceState) {
				continue; // @codeCoverageIgnore every state of a template trace holds a TemplateTraceState
			}

			$entry = (string) $state->getVar(NetteModel::VAR_ENTRY);
			$registry = $domain->registry(TemplateTraceState::ANYWHERE);
			$byEntry[$entry] = isset($byEntry[$entry])
				? $byEntry[$entry]->joinedWith($registry, 'conditionally')
				: $registry;
		}

		$joined = null;
		foreach ($byEntry as $registry) {
			$joined = $joined === null ? $registry : $joined->orWith($registry);
		}

		$joined ??= $creation;
		$sites = $hooks->getAnywhereSites();

		$assignments = [];
		foreach ($joined->getVariables() as $name => $assignment) {
			$assignments[$name] = new AssignmentFact(
				$this->valueTyper->describeReadable($assignment['type']),
				$assignment['always'] ? Certainty::HAPPENS : Certainty::MAYBE,
				self::sortedSites($sites[LatteTraceHooks::anywhereKey(TemplateRegistry::VARIABLE, $name)] ?? []),
			);
		}

		$callables = [TemplateRegistry::FILTER => [], TemplateRegistry::FUNCTION => []];
		foreach ($callables as $type => $facts) {
			foreach ($joined->getCallables($type) as $name => $registration) {
				$fact = $registration['fact'];
				$facts[$name] = $fact
					->withCertainty($registration['always'] ? Certainty::HAPPENS : Certainty::MAYBE)
					->withSites($sites[LatteTraceHooks::anywhereKey($type, $name)] ?? $fact->getSites());
			}

			$callables[$type] = $facts;
		}

		$open = [TemplateRegistry::FILTER => [], TemplateRegistry::FUNCTION => []];
		foreach ($joined->getOpenings() as $opening) {
			if ($opening['type'] !== TemplateRegistry::FILTER && $opening['type'] !== TemplateRegistry::FUNCTION) {
				continue;
			}

			$key = LatteTraceHooks::anywhereKey(
				'open:' . $opening['type'],
				$opening['method'] . "\0" . $opening['reason'],
			);
			foreach (self::sortedSites($sites[$key] ?? []) as $site) {
				$open[$opening['type']][] = $site + ['method' => $opening['method'], 'reason' => $opening['reason']];
			}
		}

		$renderSites = [];
		foreach ($hooks->getRenderSites() as $found) {
			$renderSites[] = new RenderSiteFact($found['fileArgPresent'], $found['literalPath'], $found['site']);
		}

		return [
			'assignments' => $assignments,
			'filters' => $callables[TemplateRegistry::FILTER],
			'functions' => $callables[TemplateRegistry::FUNCTION],
			'openFilterSites' => $open[TemplateRegistry::FILTER],
			'openFunctionSites' => $open[TemplateRegistry::FUNCTION],
			'renderSites' => $renderSites,
		];
	}

	/**
	 * @param list<array{file: string, line: int}> $sites
	 * @return list<array{file: string, line: int}>
	 */
	private static function sortedSites(array $sites): array
	{
		usort($sites, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

		return $sites;
	}

	/**
	 * @return ClassWide
	 */
	public function getClassWide(): array
	{
		return $this->classWide;
	}

	/**
	 * @param list<array{TemplateObservation, string}> $contexts
	 * @param PhpClosure(string): string $relativize
	 * @return list<RenderContextFact>
	 */
	private function facts(
		array $contexts,
		TemplateRegistry $external,
		PhpClosure $relativize,
		bool $presenter,
		TemplateEffects $effects,
		?ClassReflection $class,
		?string $replaced = null
	): array
	{
		$facts = [];
		foreach ($contexts as [$observation, $label]) {
			$registry = $observation->getRegistry();
			if ($observation->getIdentity() === TemplateTraceState::OWN) {
				$registry = self::withMaybe(
					$replaced === null ? $registry : $registry->loweredAll($replaced),
					$external,
				);
			}

			$file = $observation->getFile();
			$alternatives = [];
			if ($file !== null && TemplateFiles::isAlternatives($file)) {
				foreach (TemplateFiles::decode($file) as $alternative) {
					$this->renderTargets[] = $alternative + ['view' => $observation->getView()];
					$alternatives[] = [
						'kind' => $alternative['kind'],
						'path' => $alternative['path'] === '' ? '' : $relativize($alternative['path']),
					];
				}

				$file = null;
			} elseif ($file !== null) {
				$this->renderTargets[] = [
					'kind' => TemplatePathResolver::LITERAL,
					'path' => $file,
					'view' => $observation->getView(),
				];
			}

			$fact = new RenderContextFact(
				$label,
				$observation->getView(),
				$file === null ? null : $relativize($file),
				$observation->isConventional(),
				$registry->getCallables(TemplateRegistry::FILTER),
				$registry->getCallables(TemplateRegistry::FUNCTION),
				array_values($registry->getOpenings()),
				$observation->getLate(TemplateRegistry::FILTER),
				$observation->getLate(TemplateRegistry::FUNCTION),
				$this->describedVariables($registry),
				$observation->getLate(TemplateRegistry::VARIABLE),
				$alternatives,
				TemplateEffects::isEngine($observation->getIdentity()),
				$registry->getCallables(TemplateRegistry::TAG),
				$observation->getLate(TemplateRegistry::TAG),
				$observation->getIdentity() === TemplateTraceState::OWN,
				// A presenter's template is rendered by Nette: its contexts have no render statement of their own.
				$presenter && $observation->getIdentity() === TemplateTraceState::OWN ? null : $observation->getSite(),
				$registry->getCreations(),
				$presenter && $observation->getIdentity() === TemplateTraceState::OWN
					&& $observation->getEntry() !== null && $observation->getEntry() !== Lifecycle::UNKNOWN_ACTION
					? $observation->getEntry()
					: null,
				$this->passedAt($observation, $effects),
				$class === null ? null : $this->callers($observation, $effects, $class),
				$class === null ? null : $this->generic($observation, $effects, $class),
				$this->describedWrites($registry, $relativize),
			);
			$facts[serialize(self::withoutSites($fact->toArray())) . "\0" . serialize($fact->toArray())] = $fact;
		}

		ksort($facts, SORT_STRING);

		return array_values($facts);
	}

	/**
	 * The call of the way into the renderer's code that a render of a template object followed from its creation is
	 * inside of, where no path of the trace passes an object it does not follow there.
	 */
	private function passedAt(TemplateObservation $observation, TemplateEffects $effects): ?string
	{
		$through = $observation->getThrough();
		$outermost = $through === [] ? null : $through[count($through) - 1];
		if ($outermost === null || $this->callIndex === null || TemplateEffects::isHeld($observation->getIdentity())) {
			return null;
		}

		[$file, $position] = explode("\0", $outermost, 2);

		return isset($effects->getUnattributedEntries()[$outermost]) || !$this->boundary->isFirstParty($file)
			? null
			: $this->callIndex->siteAt($file, (int) $position);
	}

	/**
	 * A template object the method received in a parameter it never writes is what its callers pass: in a closed
	 * project, or for a private method, where every call of it is written.
	 *
	 * @return list<string>|null
	 */
	private function callers(TemplateObservation $observation, TemplateEffects $effects, ClassReflection $class): ?array
	{
		$parameter = $effects->parameterOf($observation->getIdentity());
		$native = $class->getNativeReflection();
		if ($parameter === null || $this->possibleCallers === null || !$native->hasMethod($parameter[1])) {
			return null;
		}

		$method = $native->getMethod($parameter[1]);
		if (
			(!$method->isPrivate() && !$this->possibleCallers->isClosedProject())
			|| !$this->possibleCallers->isCalledOnlyAsWritten($method, $class, $this->callerFiles)
		) {
			return null;
		}

		$sites = $this->callSitesOf($method);

		return $sites === null ? null : $this->throughRelays($sites, true, []);
	}

	/**
	 * A template object the method received in a parameter is what its callers pass, in any project: for a method whose
	 * `@orisai-nette-latte-generic-render` names the parameter, or one called by such methods, through those methods.
	 *
	 * @return list<string>|null
	 */
	private function generic(TemplateObservation $observation, TemplateEffects $effects, ClassReflection $class): ?array
	{
		$parameter = $effects->parameterOf($observation->getIdentity());
		$native = $class->getNativeReflection();
		if (
			$parameter === null
			|| $this->genericRenders === null
			|| $this->possibleCallers === null
			|| !$native->hasMethod($parameter[1])
		) {
			return null;
		}

		$method = $native->getMethod($parameter[1]);
		$sites = $this->callSitesOf($method);
		if ($sites === null) {
			return null;
		}

		$through = $this->throughRelays($sites, false, []);

		return $through !== $sites || $this->genericRenders->names(
			$class->getNativeMethod($parameter[1]),
			$parameter[2],
		)
			? $through
			: null;
	}

	/**
	 * A call made in a method rendering what its callers pass is each of the calls of that method; where every way in
	 * must be known, only through a method whose every call is written.
	 *
	 * @param list<string> $sites
	 * @param array<string, true> $visited
	 * @return list<string>
	 */
	private function throughRelays(array $sites, bool $complete, array $visited): array
	{
		$through = [];
		foreach ($sites as $site) {
			foreach ($this->relayedSites($site, $complete, $visited) ?? [$site] as $relayed) {
				$through[$relayed] = true;
			}
		}

		return array_keys($through);
	}

	/**
	 * @param array<string, true> $visited
	 * @return list<string>|null
	 */
	private function relayedSites(string $site, bool $complete, array $visited): ?array
	{
		$body = explode('#', $site, 2)[0];
		if ($this->genericRenders === null || isset($visited[$body]) || strpos($body, '::') === false) {
			return null;
		}

		[$className, $name] = explode('::', $body, 2);
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($name)) {
			return null;
		}

		$method = $native->getMethod($name);
		assert($this->possibleCallers !== null); // @codeCoverageIgnore assertions are off in the spawned PHPStan
		if (
			array_filter(
				$this->genericRenders->effectiveTagsOf($class->getNativeMethod($name)),
				static fn (?string $name): bool => $name !== null,
			) === []
			|| (
				$complete
				&& (
					(!$method->isPrivate() && !$this->possibleCallers->isClosedProject())
					|| !$this->possibleCallers->isCalledOnlyAsWritten($method, $class, $this->callerFiles)
				)
			)
		) {
			return null;
		}

		$sites = $this->callSitesOf($method);

		return $sites === null ? null : $this->throughRelays($sites, $complete, $visited + [$body => true]);
	}

	/**
	 * Whether a method no lifecycle path enters may run.
	 */
	private function mayRun(ReflectionMethod $method, ClassReflection $class): bool
	{
		if (
			$this->possibleCallers === null
			|| !$this->possibleCallers->isCalledOnlyAsWritten($method, $class, $this->callerFiles)
			|| (!$method->isPrivate() && !$this->possibleCallers->isClosedProject())
		) {
			return true;
		}

		return $this->callSitesOf($method) !== [];
	}

	/**
	 * @return list<string>|null
	 */
	private function callSitesOf(ReflectionMethod $method): ?array
	{
		assert($this->possibleCallers !== null); // @codeCoverageIgnore assertions are off in the spawned PHPStan
		$dependencies = [];
		$sites = $this->possibleCallers->sitesOf($method, $this->callerFiles, $dependencies);
		if ($this->valueDependencies !== null) {
			$this->valueDependencies->recordCurrent($dependencies);
		}

		return $sites;
	}

	/**
	 * @param list<PathState> $states
	 */
	private static function changesRenderTarget(array $states, ?string $initialFile): bool
	{
		foreach ($states as $state) {
			if ($state->hasVar(NetteModel::VAR_VIEW) || $state->getVar(LatteTraceHooks::VAR_FILE) !== $initialFile) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string> the methods of the last traced class no path calls that change the view or the own
	 *   template's file
	 */
	public function getRenderTargetOpeners(): array
	{
		return $this->renderTargetOpeners;
	}

	/**
	 * @return list<array{kind: string, path: string, view: string|null}> the files the renders of the last traced class
	 *   name, absolute: literal paths and patterns, with the view
	 */
	public function getRenderTargets(): array
	{
		return $this->renderTargets;
	}

	/**
	 * @return list<array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, error: string|null, variables: list<string>, inputs: list<string>}>
	 */
	public function getLocated(): array
	{
		return $this->located;
	}

	/**
	 * @return list<Binding> the calls of the last run handing a component library the path of a template its own
	 *         templates include
	 */
	public function getBindings(): array
	{
		return $this->bindings;
	}

	/**
	 * @return list<string> the files the methods of getRenderTargetOpeners() set on the own template
	 */
	public function getOpenedFiles(): array
	{
		return $this->openedFiles;
	}

	/**
	 * The data without sites, so the facts a template tracks stay the same when lines shift.
	 *
	 * @param array<mixed> $data
	 * @return array<mixed>
	 */
	private static function withoutSites(array $data): array
	{
		$stripped = [];
		foreach ($data as $key => $value) {
			if ($key === 'sites') {
				continue;
			}

			$stripped[$key] = is_array($value) ? self::withoutSites($value) : $value;
		}

		return $stripped;
	}

	/**
	 * @param list<PathState> $states
	 * @return array<int, TemplateObservation>
	 */
	private static function observations(array $states): array
	{
		$observations = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof TemplateTraceState) {
				continue; // @codeCoverageIgnore every state of a template trace holds a TemplateTraceState
			}

			foreach ($domain->getObservations() as $id => $observation) {
				$observations[$id] = $observation;
			}
		}

		ksort($observations);

		return $observations;
	}

	private function label(ClassReflection $class, bool $presenter, TemplateObservation $observation): string
	{
		$entry = $observation->getEntry() ?? '';
		if (!$presenter) {
			$native = $class->getNativeReflection();
			$declaring = $native->hasMethod($entry)
				? $native->getMethod($entry)->getDeclaringClass()->getName()
				: $class->getName();

			return $declaring . '::' . $entry . '()';
		}

		return self::actionLabel($class, $entry, $observation->getView());
	}

	private static function actionLabel(ClassReflection $class, string $entry, ?string $view): string
	{
		$view = $view === Lifecycle::UNKNOWN_ACTION ? null : $view;
		if ($entry === Lifecycle::UNKNOWN_ACTION) {
			return sprintf('an action of %s no method or template names', $class->getName())
				. ($view !== null ? sprintf(" (view '%s')", $view) : '');
		}

		return sprintf("action '%s' of %s", $entry, $class->getName())
			. ($view !== null && $view !== $entry ? sprintf(" (view '%s')", $view) : '');
	}

	/**
	 * @param list<string> $wiredTargets
	 * @param list<array{node: Closure|ArrowFunction, conditional: bool, file: string, declaringClass: ClassReflection}> $wiredClosures
	 * @param list<ReflectionMethod> $methods
	 * @return list<SignalArm>
	 */
	private function signalArms(
		Composer $composer,
		array $methods,
		array $wiredTargets,
		array $wiredClosures
	): array
	{
		$arms = [];
		$names = [];
		$byName = [];
		foreach ($methods as $method) {
			$byName[strtolower($method->getName())] = $method;
			if ($method->isPublic() && !$method->isStatic() && self::isDispatch($method->getName(), 'handle')) {
				$names[$method->getName()] = 'the signal handler';
			}
		}

		foreach ($wiredTargets as $target) {
			$names[$target] ??= 'the callback';
		}

		ksort($names, SORT_STRING);
		foreach ($names as $name => $kind) {
			$method = $byName[strtolower($name)] ?? null;
			if ($method === null) {
				continue;
			}

			$arms[] = new SignalArm(
				sprintf(
					'in %s %s::%s(), which not every request runs',
					$kind,
					$method->getDeclaringClass()->getName(),
					$method->getName(),
				),
				static fn (array $states): Flow => $kind === 'the signal handler'
					? Lifecycle::tryCall($composer, $method->getName(), $states)
					: $composer->invoke($method, $states),
			);
		}

		// A signal of a child is processed on the child, which the presenter reads lazily first: its factory runs in the
		// signal step.
		$class = $composer->getEntryClass();
		$frame = new Frame($class, $class, 'signal', '', 'signal', new ClassMethod('signal'));
		foreach (ComponentTree::factoryNames($class->getNativeReflection()) as $child) {
			$read = new CallSite(new MethodCall(
				new Variable('this'),
				new Identifier('getComponent'),
				[new Arg(new String_($child))],
			));
			$arms[] = new SignalArm(
				sprintf(
					'in a signal of the component %s of %s, which not every request runs',
					$child,
					$class->getName(),
				),
				static fn (array $states): Flow => $composer->program([$read], $frame, $states),
			);
		}

		foreach ($wiredClosures as $closure) {
			$arms[] = new SignalArm(
				sprintf('in a callback %s wires, which not every request runs', $closure['declaringClass']->getName()),
				static fn (array $states): Flow => $composer->invokeClosure(
					$closure['node'],
					$closure['declaringClass'],
					$closure['file'],
					$states,
				),
			);
		}

		return $arms;
	}

	/**
	 * @param list<ReflectionMethod> $methods
	 * @return list<string>
	 */
	private static function renderMethods(array $methods): array
	{
		$names = [];
		foreach ($methods as $method) {
			$name = $method->getName();
			if (
				$method->isPublic()
				&& !$method->isStatic()
				&& (
					$name === 'render'
					|| self::isDispatch($name, 'render')
				)
			) {
				$names[] = $name;
			}
		}

		sort($names, SORT_STRING);

		return $names;
	}

	/**
	 * @param list<ReflectionMethod> $all
	 * @return list<ReflectionMethod>
	 */
	private function publicMethods(array $all, ClassReflection $class): array
	{
		$methods = [];
		foreach ($all as $method) {
			$file = $method->getFileName();
			if (
				$method->isPublic()
				&& (!$method->isStatic() || $this->createsItsClass(
					$method,
					$class,
				) || TemplateParameters::takesTemplate($method, $this->reflectionProvider))
				&& !$method->isAbstract()
				&& !$method->isConstructor()
				&& $file !== false
				&& $this->boundary->isFirstParty($file)
			) {
				$methods[] = $method;
			}
		}

		usort($methods, static fn (ReflectionMethod $a, ReflectionMethod $b): int => $a->getName() <=> $b->getName());

		return $methods;
	}

	/**
	 * A constructor promoting a parameter into the renderer's template property: the template is what its callers pass,
	 * stored as the constructor starts, where no statement of the trace writes it.
	 */
	private function promotedTemplate(ClassReflection $class): ?string
	{
		$constructor = $class->getNativeReflection()->getConstructor();
		$file = $constructor === null ? false : $constructor->getFileName();
		$line = $constructor === null ? false : $constructor->getStartLine();
		$node = $constructor === null || $file === false || $line === false ? null : $this->summaries->methodNode(
			$file,
			$line,
			CallResolver::bodyName($constructor),
			$constructor->getDeclaringClass()->getName(),
		);
		if ($constructor === null || $node === null) {
			return null;
		}

		foreach ($node->params as $param) {
			if (
				$param->flags !== 0
				&& $param->var instanceof Variable
				&& $param->var->name === TemplateRecognizer::TEMPLATE_PROPERTY
			) {
				return $constructor->getDeclaringClass()->getName() . '::' . $constructor->getName() . '()';
			}
		}

		return null;
	}

	/**
	 * Whether a static method creates an object of the class (`new self`, `new static`, `new` of its name), whose
	 * template is the renderer's.
	 */
	private function createsItsClass(ReflectionMethod $method, ClassReflection $class): bool
	{
		$file = $method->getFileName();
		$line = $method->getStartLine();
		$node = $file === false || $line === false ? null : $this->summaries->methodNode(
			$file,
			$line,
			CallResolver::bodyName($method),
			$method->getDeclaringClass()->getName(),
		);
		if ($node === null) {
			return false;
		}

		return (new NodeFinder())->findFirst(
			$node->stmts ?? [],
			static fn (Node $candidate): bool => $candidate instanceof New_
				&& $candidate->class instanceof Name
				&& (
					in_array($candidate->class->toLowerString(), ['self', 'static'], true)
					|| strtolower(ltrim($candidate->class->toString(), '\\')) === strtolower($class->getName())
				),
		) !== null;
	}

	/**
	 * Whether a method runs only where a traced call enters it: no outside code can call it, as it is not public and no
	 * callable in its file names it.
	 *
	 * @param array<string, true> $called
	 */
	private function runsOnlyThroughItsCalls(ReflectionMethod $method, array $called): bool
	{
		$file = $method->getFileName();
		if (
			$method->isPublic()
			|| $file === false
			|| !isset($called[Composer::methodKey($method->getDeclaringClass()->getName(), $method->getName())])
		) {
			return false;
		}

		$name = strtolower($method->getName());
		foreach ($this->summaries->methodNodes($file) as [$node]) {
			$referenced = (new NodeFinder())->findFirst(
				$node->stmts ?? [],
				static fn (Node $candidate): bool => ($candidate instanceof String_
						&& strtolower($candidate->value) === $name)
					|| ($candidate instanceof CallLike
						&& $candidate->isPartialFunctionApplication()
						&& ($candidate instanceof MethodCall || $candidate instanceof StaticCall)
						&& $candidate->name instanceof Identifier
						&& strtolower($candidate->name->toString()) === $name),
			);
			if ($referenced !== null) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The first-party methods of the class no path entered: called from outside at times nothing proves.
	 *
	 * @param array<string, true> $entered
	 * @return list<ReflectionMethod>
	 */
	private function unreachedMethods(
		array $entered,
		?ReflectionMethod $createTemplate,
		ClassReflection $class
	): array
	{
		$methods = [];
		foreach (WrittenMethods::in(
			$class->getNativeReflection(),
			[$this->boundary, 'isFirstParty'],
		) as $method) {
			if (
				($method->isStatic() && !$this->createsItsClass(
					$method,
					$class,
				) && !TemplateParameters::takesTemplate($method, $this->reflectionProvider))
				|| $method->isAbstract()
				|| isset($entered[Composer::methodKey($method->getDeclaringClass()->getName(), $method->getName())])
				|| ($createTemplate !== null && $method->getName() === $createTemplate->getName())
			) {
				continue;
			}

			$methods[] = $method;
		}

		usort($methods, static fn (ReflectionMethod $a, ReflectionMethod $b): int => $a->getName() <=> $b->getName());

		return $methods;
	}

	/**
	 * @return array<string, DescribedAssignment>
	 */
	private function describedVariables(TemplateRegistry $registry): array
	{
		$variables = [];
		foreach ($registry->getVariables() as $name => $assignment) {
			$variables[$name] = [
				'always' => $assignment['always'],
				'type' => $this->valueTyper->describeReadable($assignment['type']),
				'reason' => $assignment['reason'],
			];
		}

		return $variables;
	}

	/**
	 * @param PhpClosure(string): string $relativize
	 * @return Writes
	 */
	private function describedWrites(TemplateRegistry $registry, PhpClosure $relativize): array
	{
		$described = [];
		foreach ($registry->getVariables() as $name => $assignment) {
			$variable = $this->valueTyper->describeReadable($assignment['type']);
			foreach ($assignment['writes'] as $write) {
				$type = $write['type'] === $assignment['type'] && strpos($variable, 'mixed') === false
					? $variable
					: $this->valueTyper->describeStated($write['type']);
				$place = sprintf('%s (%s)', $write['in'], $relativize($write['file']));
				$described[$place][$name][$write['how']] = $type === $variable ? null : $type;
			}
		}

		foreach ($described as $place => $variables) {
			ksort($variables, SORT_STRING);
			foreach ($variables as $name => $writes) {
				ksort($writes, SORT_STRING);
				$variables[$name] = $writes;
			}

			$described[$place] = $variables;
		}

		return $described;
	}

	private static function withExternal(
		TemplateRegistry $into,
		TemplateRegistry $registry,
		TemplateRegistry $creation,
		string $reason
	): TemplateRegistry
	{
		foreach ([TemplateRegistry::FILTER, TemplateRegistry::FUNCTION, TemplateRegistry::TAG] as $type) {
			$created = $creation->getCallables($type);
			foreach ($registry->getCallables($type) as $name => $registration) {
				if (isset($created[$name]) || isset($into->getCallables($type)[$name])) {
					continue;
				}

				$into = $into->withRegistration(
					$type,
					$name,
					['always' => false, 'fact' => TemplateRegistry::lowered(
						$registration,
						$reason,
					)['fact'], 'reason' => $reason],
				);
			}
		}

		$created = $creation->getVariables();
		foreach ($registry->getVariables() as $name => $assignment) {
			if (isset($created[$name]) || isset($into->getVariables()[$name])) {
				continue;
			}

			$into = $into->withAssignment(
				$name,
				['always' => false, 'type' => $assignment['type'], 'reason' => $reason, 'writes' => $assignment['writes']],
			);
		}

		foreach ($registry->getOpenings() as $opening) {
			$into = $into->withOpening($opening['type'], $opening['reason'], $opening['method']);
		}

		return $into;
	}

	/**
	 * The registry with what an outside caller may have registered before the render, unless the path itself always did.
	 */
	private static function withMaybe(TemplateRegistry $registry, TemplateRegistry $external): TemplateRegistry
	{
		foreach ([TemplateRegistry::FILTER, TemplateRegistry::FUNCTION, TemplateRegistry::TAG] as $type) {
			$own = $registry->getCallables($type);
			foreach ($external->getCallables($type) as $name => $registration) {
				if (isset($own[$name])) {
					continue;
				}

				$registry = $registry->withRegistration($type, $name, $registration);
			}
		}

		$own = $registry->getVariables();
		foreach ($external->getVariables() as $name => $assignment) {
			if (!isset($own[$name])) {
				$registry = $registry->withAssignment($name, $assignment);
			}
		}

		foreach ($external->getOpenings() as $opening) {
			$registry = $registry->withOpening($opening['type'], $opening['reason'], $opening['method']);
		}

		return $registry;
	}

	private static function isDispatch(string $name, string $prefix): bool
	{
		return strtolower(substr($name, 0, strlen($prefix))) === $prefix
			&& preg_match('~^[A-Z0-9]~', substr($name, strlen($prefix))) === 1
			&& lcfirst($name) === $name;
	}

}
