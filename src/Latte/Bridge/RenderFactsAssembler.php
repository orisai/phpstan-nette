<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use Closure as PhpClosure;
use Latte\Engine as LatteEngine;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use OriPhpstan\Nette\Latte\Bridge\Callers\MethodCallIndex;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\TemplateDirectoryListing;
use OriPhpstan\Nette\Latte\Bridge\Tracing\RenderContextTracer;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateParameters;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplatePathResolver;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use OriPhpstan\Nette\Latte\Locator\TemplateLocators;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridBinding;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\WrittenMethods;
use OriPhpstan\Nette\Support\NamedPath;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\ObjectType;
use ReflectionNamedType;
use Throwable;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_unique;
use function array_values;
use function assert;
use function basename;
use function count;
use function dirname;
use function fnmatch;
use function implode;
use function in_array;
use function is_file;
use function is_readable;
use function lcfirst;
use function ltrim;
use function realpath;
use function rtrim;
use function serialize;
use function sha1_file;
use function sort;
use function sprintf;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;
use function usort;
use const SORT_STRING;

/**
 * The render facts of a renderer, assembled from what its trace observes: the render contexts, the views, mutations
 * and setFile() targets, the template class and the discovery candidates.
 *
 * @phpstan-type ViewEntry array{certainty: Certainty::HAPPENS|Certainty::MAYBE, sites: list<array{file: string, line: int}>, sources: list<MutationFact|string>}
 * @phpstan-import-type OpenRender from DiscoveryFact
 */
final class RenderFactsAssembler
{

	private const CREATE_TEMPLATE_METHOD = 'createTemplate';

	/** The most files one pattern links: beyond it, the pattern says too little to name the templates rendered. */
	public const MAX_PATTERN_FILES = 64;

	private const ENGINE_FILE_REASON = 'render argument of a Latte engine is not statically resolvable';

	private const ACTION_METHOD_PREFIX = 'action';

	private const RENDER_METHOD_PREFIX = 'render';

	private ReflectionProvider $reflectionProvider;

	private DiscoveryResolver $discoveryResolver;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	private CallResolver $calls;

	private TemplateRecognizer $recognizer;

	private RenderContextTracer $tracer;

	private TemplateLocators $locators;

	private TemplateClassCandidates $templateClasses;

	private FileReplacement $replacement;

	/** @var array<string, true> the patterns of the last class matching more templates than it links */
	private array $widePatterns = [];

	/**
	 * @param list<string> $firstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 * @param list<TemplateLocator> $templateLocators
	 * @param list<EventHandlerSource> $eventHandlerSources
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		array $firstPartyPaths,
		TemplateFactoryDefaultResolver $templateFactoryDefault,
		DiscoveryResolver $discoveryResolver,
		ScopeValueTyper $valueTyper,
		array $earlyTerminatingMethodCalls = [],
		array $templateLocators = [],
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
		$this->locators = new TemplateLocators($templateLocators);

		$this->reflectionProvider = $reflectionProvider;
		$this->discoveryResolver = $discoveryResolver;
		$this->summaries = $summaries;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->calls = new CallResolver();
		$this->recognizer = new TemplateRecognizer(
			$reflectionProvider,
			$this->summaries,
			$this->boundary,
			$this->calls,
			$valueDependencies,
			$this->replacement,
		);
		$this->tracer = new RenderContextTracer(
			$reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$this->recognizer,
			new NetteModel($earlyTerminatingMethodCalls),
			$valueTyper->forBoundary(PhpClosure::fromCallable([$this->boundary, 'isFirstParty'])),
			$this->locators,
			$fileTypeMapper,
			$eventHandlerSources,
			$valueDependencies,
			$finality,
			$callIndex,
			$testCode,
			$genericRenders,
			$this->replacement,
		);
		$this->templateClasses = new TemplateClassCandidates(
			$reflectionProvider,
			$this->recognizer,
			$this->calls,
			$this->summaries,
			$this->boundary,
			$templateFactoryDefault,
		);
	}

	/**
	 * Runs the Latte trace of the body holding a dumpTrace() call, with the dump attached.
	 */
	public function traceForDump(Scope $scope, DumpedTrace $trace): bool
	{
		return $this->tracer->traceForDump($scope, $trace);
	}

	/**
	 * How many times the traces entered a body.
	 */
	public function getBodiesEntered(): int
	{
		return $this->tracer->getBodiesEntered();
	}

	/**
	 * The renderer name of a script: its path as the discovery store names files.
	 */
	public function scriptName(string $file): string
	{
		return $this->discoveryResolver->relativize($file);
	}

	/**
	 * Frees what the walks parsed and summarized once they read more files than kept; a later walk reads it again.
	 */
	public function release(int $keptFiles = 0): void
	{
		if ($this->summaries->filesReadSinceRelease() > $keptFiles) {
			$this->tracer->release();
		}
	}

	/**
	 * Where the lifecycle paths of a first-party presenter end for one action, traced on their own.
	 *
	 * @return list<array{entry: string, sent: string|null, responded: string|null, respondedAt: string|null, rendered: bool, renders: list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>, fileSite: string|null, failed: bool, external: bool, creation: bool, everyAction: bool, sites: array<string, bool>}>|null
	 *   null for a presenter a class outside the first-party paths declares a part of
	 */
	public function actionEnds(ClassReflection $presenter, string $action): ?array
	{
		$chain = $this->appAncestorChain($presenter);
		$beyond = $chain[count($chain) - 1]->getParentClass();
		if ($beyond !== null && strncmp($beyond->getName(), 'Nette\\', 6) !== 0) {
			return null;
		}

		foreach ($chain as $ancestor) {
			foreach ([$ancestor, ...array_values(self::usedTraits($ancestor))] as $declaring) {
				$file = $declaring->getFileName();
				if ($file === null || !$this->isUnderAppRoot($file)) {
					return null;
				}
			}
		}

		return $this->tracer->actionEnds($presenter, $action);
	}

	public function factsFor(string $className): PhpRenderFacts
	{
		$facts = $this->facts($className, true);
		assert($facts !== null);

		return $facts;
	}

	/**
	 * The facts of a class or script that does not render, found without a walk.
	 *
	 * @return PhpRenderFacts|null null for one that renders
	 */
	public function nonRenderingFactsFor(string $className): ?PhpRenderFacts
	{
		return $this->facts($className, false);
	}

	private function facts(string $className, bool $walk): ?PhpRenderFacts
	{
		if (ScriptUnit::is($className)) {
			return $this->factsForScript($className, $walk);
		}

		$className = ltrim($className, '\\');
		if (!$this->recognizer->hasClass($className)) {
			return PhpRenderFacts::empty();
		}

		$classReflection = $this->reflectionProvider->getClass($className);
		$ownFile = $classReflection->getFileName();
		if ($ownFile === null) {
			return PhpRenderFacts::empty();
		}

		if (!$this->qualifies($classReflection, $ownFile)) {
			return new PhpRenderFacts(
				[],
				[],
				null,
				[],
				[$ownFile, ...$this->templateClasses->judgedFiles($classReflection)],
			);
		}

		if (!$walk) {
			return null;
		}

		// The files declaring the class: an edit of a declaration (a property, a phpdoc, a method no path runs) changes
		// what reflection answers about it.
		$readSet = $this->templateClasses->judgedFiles($classReflection);
		foreach ($this->appAncestorChain($classReflection) as $ancestor) {
			foreach ([$ancestor, ...array_values(self::usedTraits($ancestor))] as $declaring) {
				$file = $declaring->getFileName();
				if ($file !== null && $this->isUnderAppRoot($file) && !in_array($file, $readSet, true)) {
					$readSet[] = $file;
				}
			}
		}

		return $this->tracedFacts($classReflection, $readSet);
	}

	/**
	 * The facts of a trace run for every action a method or a template file gives; the views, the mutations and the
	 * setFile() targets are read off where its paths ran them.
	 *
	 * @param list<string> $readSet
	 */
	private function tracedFacts(ClassReflection $classReflection, array $readSet): PhpRenderFacts
	{
		$presenter = $classReflection->is(UiPresenter::class);
		/** @var array<ViewEntry> $viewBuilder */
		$viewBuilder = [];
		$actionNames = [];
		$offeredProbes = [];
		if ($presenter) {
			foreach ($this->methodDerivedViewSeeds($classReflection) as $seed) {
				$viewBuilder[$seed['view']] = self::mergedViewEntry(
					$viewBuilder[$seed['view']] ?? null,
					Certainty::HAPPENS,
					[$seed['site']],
					[$seed['method']],
				);
				$actionNames[] = $seed['view'];
			}

			$offered = $this->discoveryResolver->offeredViews($classReflection);
			$offeredProbes = $offered['probes'];
			foreach ($offered['views'] as $view) {
				$actionNames[] = $view;
			}

			if ($actionNames === [] && self::answersByItsTemplateOnly($classReflection)) {
				$viewBuilder[NetteModel::DEFAULT_ACTION] = self::mergedViewEntry(
					null,
					Certainty::HAPPENS,
					[[
						'file' => (string) $classReflection->getFileName(),
						'line' => $classReflection->getNativeReflection()->getStartLine(),
					]],
					[NetteModel::DEFAULT_ACTION],
				);
				$actionNames[] = NetteModel::DEFAULT_ACTION;
			}
		}

		$actionNames = array_values(array_unique($actionNames));
		sort($actionNames, SORT_STRING);

		$discoveryResolver = $this->discoveryResolver;
		$renderContexts = $this->tracer->contextsFor(
			$classReflection,
			$actionNames,
			static fn (string $path): string => $discoveryResolver->relativize($path),
			$readSet,
		);

		$templateClass = $this->templateClasses->of($classReflection, $this->runBodies($classReflection));

		$boundary = $this->boundary;
		$sites = LifecycleSiteFacts::of(
			$presenter,
			$this->tracer->getLifecycleSites(),
			$this->tracer->getLifecycleStates(),
			static fn (string $file): bool => $boundary->isFirstParty($file),
			fn (string $method, string $file, int $line): ?string => $this->conventionReturnPath(
				$classReflection,
				$method,
				$file,
				$line,
				$readSet,
			),
		);

		foreach ($sites->getViews() as $view => $entry) {
			$viewBuilder[$view] = self::mergedViewEntry(
				$viewBuilder[$view] ?? null,
				$entry['certainty'],
				$entry['sites'],
				$entry['sources'],
			);
		}

		$views = [];
		$viewNames = [];
		foreach ($viewBuilder as $view => $entry) {
			$views[(string) $view] = new ViewFact(
				(string) $view,
				$entry['certainty'],
				$entry['sites'],
				$entry['sources'],
			);
			$viewNames[] = (string) $view;
		}

		$discovery = $this->discoveryResolver
			->resolve(
				$classReflection,
				$presenter,
				$viewNames,
				$sites->getEntries(),
				$sites->getLayouts(),
				$sites->getFormulaViews(),
			)
			->withAddedCandidates([], $offeredProbes);

		$openedFiles = $this->tracer->getOpenedFiles();
		$discovery = $discovery->withRenderedCandidates(
			static function (string $view, string $path) use ($renderContexts, $openedFiles): bool {
				if (in_array($path, $openedFiles, true)) {
					return true;
				}

				foreach ($renderContexts as $context) {
					$contextView = $context->getView();
					if ($view !== '' && $contextView !== null && $contextView !== $view) {
						continue;
					}

					if ($context->getFile() === $path) {
						return true;
					}

					foreach ($context->getAlternatives() as $alternative) {
						if ($alternative['kind'] === TemplatePathResolver::LITERAL && $alternative['path'] === $path) {
							return true;
						}
					}
				}

				return false;
			},
		);

		$discovery = $this->withRenderTargets($discovery, $presenter);
		if (!$this->leavesItsRendersToSubclasses($classReflection)) {
			$discovery = self::withOpenRenders($discovery, $renderContexts, $this->widePatterns);
		}

		$discovery = $this->withBindings($this->withLocated($discovery, $classReflection->getName()))
			->withUncalledRenders($this->tracer->getUncalledRenders());

		$classWide = $this->tracer->getClassWide();

		return new PhpRenderFacts(
			$classWide['assignments'],
			$sites->getSetFiles(),
			$templateClass['templateClass'],
			$classWide['renderSites'],
			$readSet,
			$templateClass['candidates'],
			$views,
			$sites->getMutations(),
			$sites->hasOpenViewSet(),
			$discovery,
			$templateClass['control'],
			$classWide['filters'],
			$classWide['openFilterSites'],
			$classWide['functions'],
			$classWide['openFunctionSites'],
			$renderContexts,
			$this->tracer->getRenderTargetOpeners(),
			$this->tracer->getEndContexts(),
			$this->tracer->isLifecycleTraced(),
			$sites->getUnsentSetups(),
		);
	}

	/**
	 * The facts of a script, rendering through what its top-level statements and functions call: a template locator's
	 * method, an engine it creates, a template it creates.
	 */
	private function factsForScript(string $name, bool $walk): ?PhpRenderFacts
	{
		$file = $this->replacement->toAnalysed($this->discoveryResolver->absolutize($name));
		if (!is_file($file) || !is_readable($file)) {
			return PhpRenderFacts::empty();
		}

		if (!$this->isUnderAppRoot($file)) {
			return new PhpRenderFacts([], [], null, [], [$file]);
		}

		try {
			$main = $this->summaries->scriptNode($file);
			$functions = array_values($this->summaries->functionNodes($file));
		} catch (Throwable $e) { // @codeCoverageIgnoreStart the summaries turn parse and read failures into no statements
			return new PhpRenderFacts([], [], null, [], [$file]);
		} // @codeCoverageIgnoreEnd

		$bodies = $main === null ? [] : [$main];
		foreach ($functions as [, $node]) {
			$bodies[] = $node;
		}

		if (!$this->scriptQualifies($bodies)) {
			return new PhpRenderFacts([], [], null, [], [$file]);
		}

		if (!$walk) {
			return null;
		}

		$readSet = [$file];
		$discoveryResolver = $this->discoveryResolver;
		$renderContexts = $this->tracer->contextsForScript(
			$file,
			$name,
			$main,
			$functions,
			static fn (string $path): string => $discoveryResolver->relativize($path),
			$readSet,
		);

		return new PhpRenderFacts(
			[],
			[],
			$this->templateClasses->none(),
			[],
			$readSet,
			[],
			[],
			[],
			false,
			$this->withBindings($this->withLocated(
				self::withOpenRenders(
					$this->withRenderTargets(new DiscoveryFact([], [], [], []), false),
					$renderContexts,
					$this->widePatterns,
				),
				$name,
			)),
			null,
			[],
			[],
			[],
			[],
			$renderContexts,
			[],
		);
	}

	/**
	 * @param list<Function_> $bodies
	 */
	private function scriptQualifies(array $bodies): bool
	{
		$locators = $this->locators;
		foreach ($bodies as $body) {
			foreach ((new NodeFinder())->find($body->stmts, static fn (Node $node): bool => $node instanceof New_
					|| (($node instanceof MethodCall || $node instanceof StaticCall) && $node->name instanceof Identifier)) as $node) {
				if ($node instanceof New_) {
					if (!$node->class instanceof Name) {
						continue;
					}

					$className = ltrim($node->class->toString(), '\\');
					if (
						$this->recognizer->hasClass($className)
						&& $this->reflectionProvider->getClass($className)->is(LatteEngine::class)
					) {
						return true;
					}

					continue;
				}

				if (
					($node instanceof MethodCall || $node instanceof StaticCall)
					&& $node->name instanceof Identifier
					&& (
						$locators->locates($node->name->toString())
						|| strtolower($node->name->toString()) === strtolower(self::CREATE_TEMPLATE_METHOD)
					)
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The discovery with every file the renders name (a literal one, each file a pattern matches, up to
	 * MAX_PATTERN_FILES) as a candidate of the view rendering it, with the probes reading them.
	 */
	private function withRenderTargets(DiscoveryFact $discovery, bool $presenter): DiscoveryFact
	{
		$this->widePatterns = [];
		$added = [];
		$probes = [];
		$buckets = $discovery->getViewCandidates();
		foreach ($this->tracer->getRenderTargets() as $target) {
			$view = $presenter && $target['view'] !== null && array_key_exists($target['view'], $buckets)
				? $target['view']
				: '';
			if ($target['kind'] === TemplatePathResolver::LITERAL) {
				$exists = NamedPath::isFile($target['path']);
				$probes[] = ['path' => $target['path'], 'kind' => DiscoveryFact::PROBE_FILE, 'result' => $exists];
				if ($exists) {
					$added[$view][] = new CandidatePath(
						$this->discoveryResolver->relativize($target['path']),
						true,
						true,
						CandidatePath::KIND_SET_FILE,
					);
				}

				continue;
			}

			if ($target['kind'] !== TemplatePathResolver::PATTERN) {
				continue;
			}

			$directory = dirname($target['path']);
			$names = TemplateDirectoryListing::names($directory);
			$probes[] = [
				'path' => $directory,
				'kind' => DiscoveryFact::PROBE_LISTING,
				'result' => TemplateDirectoryListing::digestOf($names),
			];
			$matched = [];
			foreach ($names as $name) {
				if (fnmatch(basename($target['path']), $name)) {
					$matched[] = $directory . '/' . $name;
				}
			}

			if (count($matched) > self::MAX_PATTERN_FILES) {
				$this->widePatterns[$this->discoveryResolver->relativize($target['path'])] = true;

				continue;
			}

			foreach ($matched as $path) {
				$added[$view][] = new CandidatePath(
					$this->discoveryResolver->relativize($path),
					true,
					true,
					CandidatePath::KIND_SET_FILE,
				);
			}
		}

		return $added === [] && $probes === [] ? $discovery : $discovery->withAddedCandidates($added, $probes);
	}

	/**
	 * Whether every object of the class is of a subclass whose own facts hold the renders it inherits.
	 */
	private function leavesItsRendersToSubclasses(ClassReflection $class): bool
	{
		return $class->isAbstract() && ($this->hasTemplateSurface($class) || $this->takesATemplate($class));
	}

	/**
	 * Adds the renders of a file no path names whose callers are not all known, and those of a pattern matching too many
	 * files.
	 *
	 * @param list<RenderContextFact> $contexts
	 * @param array<string, true> $widePatterns
	 */
	private static function withOpenRenders(
		DiscoveryFact $discovery,
		array $contexts,
		array $widePatterns
	): DiscoveryFact
	{
		$renders = [];
		foreach ($contexts as $context) {
			$pattern = null;
			foreach ($context->getAlternatives() as $alternative) {
				if (
					$alternative['kind'] === TemplatePathResolver::PATTERN
					&& isset($widePatterns[$alternative['path']])
				) {
					$pattern = $alternative['path'];
				}
			}

			if (
				$pattern === null
				&& (
					!RenderContextSelection::rendersAnyFile($context)
					|| $context->getCallers() !== null
					|| (!$context->isEngine() && $discovery->getOpaques() === [])
				)
			) {
				continue;
			}

			$reason = $context->isEngine() ? self::ENGINE_FILE_REASON : null;
			if ($pattern !== null) {
				$reason = sprintf(
					"the path '%s' matches more than %d templates, so none of them is known to be rendered",
					$pattern,
					self::MAX_PATTERN_FILES,
				);
			}

			$site = $context->isEngine() ? $context->getSite() : null;
			$render = [
				'by' => $pattern === null
					? $context->getLabel() . ' renders a template whose path is not known'
					: sprintf(
						"%s renders one of the more than %d templates '%s' matches",
						$context->getLabel(),
						self::MAX_PATTERN_FILES,
						$pattern,
					),
				'variables' => array_keys($context->getVariables()),
				'reason' => $reason,
				'file' => $site['file'] ?? null,
				'line' => $site['line'] ?? null,
			];
			$customs = [];
			foreach (['filter', 'function', 'tag'] as $type) {
				$names = array_map('strval', array_keys($context->getRegistrations($type)));
				if ($names !== []) {
					$customs[$type] = $names;
				}
			}

			if ($customs !== []) {
				$render['customs'] = $customs;
			}

			$renders[serialize($render)] = $render;
		}

		return $renders === [] ? $discovery : $discovery->withOpenRenders(array_values($renders));
	}

	private function qualifies(ClassReflection $classReflection, string $ownFile): bool
	{
		if (!$this->isUnderAppRoot($ownFile)) {
			return false;
		}

		if ($this->hasTemplateSurface($classReflection) || $this->takesATemplate($classReflection)) {
			return true;
		}

		$methods = $this->callsAndInstantiations($ownFile);

		return $this->callsCreateTemplate($classReflection, $methods)
			|| $this->usesAnEngine($classReflection, $methods)
			|| $this->callsALocatedMethod($classReflection, $methods)
			|| $this->callsADatagridMethod($classReflection, $methods);
	}

	/**
	 * The calls and the instantiations of each method of the file, in their order, found in one pass for the checks.
	 *
	 * @return list<array{calls: list<MethodCall|StaticCall>, news: list<New_>}>
	 */
	private function callsAndInstantiations(string $file): array
	{
		$methods = [];
		foreach ($this->summaries->methodNodes($file) as [$method]) {
			$calls = [];
			$news = [];
			foreach ((new NodeFinder())->find(
				$method,
				static fn (Node $node): bool => $node instanceof MethodCall
					|| $node instanceof StaticCall
					|| $node instanceof New_,
			) as $node) {
				if ($node instanceof New_) {
					$news[] = $node;
				} elseif ($node instanceof MethodCall || $node instanceof StaticCall) {
					$calls[] = $node;
				}
			}

			$methods[] = ['calls' => $calls, 'news' => $news];
		}

		return $methods;
	}

	/**
	 * @param list<array{calls: list<MethodCall|StaticCall>, news: list<New_>}> $methods
	 */
	private function callsALocatedMethod(ClassReflection $classReflection, array $methods): bool
	{
		$locators = $this->locators;
		foreach ($methods as ['calls' => $calls]) {
			foreach ($calls as $call) {
				if (!$call->name instanceof Identifier || !$locators->locates($call->name->toString())) {
					continue;
				}

				$target = $this->calls->resolve($call, $classReflection, $classReflection);
				if ($target === null && $call instanceof MethodCall) {
					$receiver = $this->recognizer->classOfReceiverExpr($call->var, $classReflection, $classReflection);
					if ($receiver === null) {
						return true;
					}

					$native = $receiver->getNativeReflection();
					$target = $native->hasMethod($call->name->toString())
						? $native->getMethod($call->name->toString())
						: null;
				}

				if ($target !== null && $locators->forMethod($target) !== null) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param list<array{calls: list<MethodCall|StaticCall>, news: list<New_>}> $methods
	 */
	private function callsADatagridMethod(ClassReflection $classReflection, array $methods): bool
	{
		$model = DatagridModel::installed();
		if ($model === null) {
			return false;
		}

		foreach ($methods as ['calls' => $calls]) {
			foreach ($calls as $call) {
				if (
					!$call instanceof MethodCall
					|| !$call->name instanceof Identifier
					|| !in_array(strtolower($call->name->toString()), DatagridModel::METHOD_NAMES, true)
				) {
					continue;
				}

				$target = $this->calls->resolve($call, $classReflection, $classReflection);
				if ($target === null) {
					$receiver = $this->recognizer->classOfReceiverExpr($call->var, $classReflection, $classReflection);
					$native = $receiver === null ? null : $receiver->getNativeReflection();
					$target = $native !== null && $native->hasMethod($call->name->toString())
						? $native->getMethod($call->name->toString())
						: null;
				}

				if (
					$target !== null
					&& $model->callOf($target->getDeclaringClass()->getName(), $target->getName()) !== null
				) {
					return true;
				}
			}
		}

		return false;
	}

	private function withLocated(DiscoveryFact $discovery, string $renderer): DiscoveryFact
	{
		$openRenders = [];
		$opaques = [];
		$missing = [];
		$probes = [];
		foreach ($this->tracer->getLocated() as $located) {
			foreach ($located['inputs'] as $file) {
				$probes[] = [
					'path' => $file,
					'kind' => DiscoveryFact::PROBE_CONTENT,
					'result' => is_file($file) ? (string) sha1_file($file) : '',
				];
			}

			foreach ($located['listings'] as $directory) {
				$probes[] = [
					'path' => $directory,
					'kind' => DiscoveryFact::PROBE_LISTING,
					'result' => TemplateDirectoryListing::digestOf(TemplateDirectoryListing::names($directory)),
				];
			}

			$by = sprintf('template locator %s for %s()', $located['locator'], $located['call']);
			if ($located['targets'] === null) {
				$opaques[] = [
					'reason' => $by . ' could not locate the template of the call'
						. ($located['error'] === null ? '' : ': ' . rtrim($located['error'], '.')),
					'line' => $located['line'],
				];
				$openRenders[] = [
					'by' => sprintf('%s calls %s(), whose template is not known', $renderer, $located['call']),
					'variables' => $located['variables'],
					'reason' => null,
					'file' => null,
					'line' => null,
				];

				continue;
			}

			foreach ($located['targets'] as $target) {
				if ($target['kind'] !== TemplatePathResolver::LITERAL || NamedPath::isFile($target['path'])) {
					continue;
				}

				$missing[] = [
					'path' => $this->discoveryResolver->relativize($target['path']),
					'file' => $located['file'],
					'line' => $located['line'],
					'reason' => 'Located by ' . $by . '.',
				];
			}
		}

		return $opaques === [] && $missing === [] && $probes === []
			? $discovery
			: $discovery->withLocated($opaques, $missing, $probes)->withOpenRenders($openRenders);
	}

	/**
	 * Records the templates the traced calls hand a component library whose own templates include them: a path the
	 * call does not name as a constant string as opaque, a file that does not exist as missing.
	 */
	private function withBindings(DiscoveryFact $discovery): DiscoveryFact
	{
		$model = DatagridModel::installed();
		$bindings = $this->tracer->getBindings();
		if ($model === null || $bindings === []) {
			return $discovery;
		}

		$opaques = [];
		$missing = [];
		$probes = [];
		$records = [];
		$templates = $this->datagridTemplates($model);
		foreach ($bindings as $binding) {
			if (!$this->boundary->isFirstParty($binding['file'])) {
				continue;
			}

			if ($binding['paths'] === []) {
				$opaques[] = [
					'reason' => sprintf(
						'the template path handed to %s() is not a constant string',
						$binding['call'],
					),
					'line' => $binding['line'],
				];

				continue;
			}

			$variables = null;
			if ($binding['variables'] !== null) {
				$variables = [];
				foreach ($binding['variables'] as [$name, $type, $maybe]) {
					$variables[] = [$name, ScopeValueTyper::describe($type), $maybe];
				}
			}

			$receiver = [];
			foreach ($binding['receivers'] as $class) {
				$receiver[] = '\\' . $class;
			}

			$payload = DatagridBinding::encode(DatagridBinding::edges(
				$model,
				$binding['sites'],
				$templates,
				$receiver === [] ? 'mixed' : implode('|', $receiver),
				$variables,
				$binding['call'],
			));
			foreach ($binding['paths'] as $path) {
				if (!FileSystem::isAbsolute($path)) {
					$opaques[] = [
						'reason' => sprintf(
							"the template path handed to %s() is relative, which the grid's templates resolve",
							$binding['call'],
						),
						'line' => $binding['line'],
					];

					continue;
				}

				$exists = NamedPath::isFile($path);
				$probes[] = ['path' => $path, 'kind' => DiscoveryFact::PROBE_FILE, 'result' => $exists];
				$relative = $this->discoveryResolver->relativize($path);
				if (!$exists) {
					$missing[] = [
						'path' => $relative,
						'file' => $binding['file'],
						'line' => $binding['line'],
						'reason' => sprintf('Handed to %s().', $binding['call']),
					];

					continue;
				}

				$records[] = ['path' => $relative, 'binding' => $payload];
			}
		}

		return $discovery->withBindings($opaques, $missing, $probes, $records);
	}

	/**
	 * The directory of the grid's own templates, project-relative.
	 */
	private function datagridTemplates(DatagridModel $model): string
	{
		$file = $this->reflectionProvider->hasClass($model->getGridClass())
			? $this->reflectionProvider->getClass($model->getGridClass())->getFileName()
			: null;

		if ($file === null) {
			return ''; // @codeCoverageIgnore the installed major's grid class exists
		}

		$directory = dirname($this->replacement->toProject($file)) . '/' . DatagridModel::TEMPLATES_DIRECTORY;

		$real = realpath($directory);

		return $this->discoveryResolver->relativize($real === false ? $directory : $real);
	}

	/**
	 * Whether the class renders through a Latte engine of its own, created in place or held in a property.
	 *
	 * @param list<array{calls: list<MethodCall|StaticCall>, news: list<New_>}> $methods
	 */
	private function usesAnEngine(ClassReflection $classReflection, array $methods): bool
	{
		$engine = new ObjectType(LatteEngine::class);
		foreach ($classReflection->getNativeReflection()->getProperties() as $property) {
			$native = $property->getType();
			if ($native instanceof ReflectionNamedType && $native->isBuiltin() && !in_array(
				$native->getName(),
				['object', 'mixed', 'iterable'],
				true,
			)) {
				continue;
			}

			if (!$classReflection->hasNativeProperty($property->getName())) {
				continue; // @codeCoverageIgnore the native reflection lists only the properties it has
			}

			$type = $classReflection->getNativeProperty($property->getName())->getReadableType();
			if ($type->getObjectClassNames() !== [] && $engine->isSuperTypeOf($type)->yes()) {
				return true;
			}
		}

		foreach ($methods as ['news' => $news]) {
			foreach ($news as $new) {
				if (!$new->class instanceof Name) {
					continue;
				}

				$className = ltrim($new->class->toString(), '\\');
				if (
					$this->recognizer->hasClass($className)
					&& $this->reflectionProvider->getClass($className)->is(LatteEngine::class)
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a first-party method takes a template object, rendering what its callers pass.
	 */
	private function takesATemplate(ClassReflection $classReflection): bool
	{
		foreach (WrittenMethods::in(
			$classReflection->getNativeReflection(),
			[$this->boundary, 'isFirstParty'],
		) as $method) {
			if (TemplateParameters::takesTemplate($method, $this->reflectionProvider)) {
				return true;
			}
		}

		return false;
	}

	private function hasTemplateSurface(ClassReflection $classReflection): bool
	{
		return $this->recognizer->isTemplateIshType($this->recognizer->templatePropertyType($classReflection))
			|| $this->recognizer->isTemplateIshType(
				$this->recognizer->methodReturnType($classReflection, self::CREATE_TEMPLATE_METHOD),
			)
			|| $this->recognizer->isTemplateIshType(
				$this->recognizer->methodReturnType($classReflection, TemplateRecognizer::GET_TEMPLATE_METHOD),
			);
	}

	/**
	 * @param list<array{calls: list<MethodCall|StaticCall>, news: list<New_>}> $methods
	 */
	private function callsCreateTemplate(ClassReflection $classReflection, array $methods): bool
	{
		foreach ($methods as ['calls' => $calls]) {
			foreach ($calls as $call) {
				if (
					$this->recognizer->isTrustedCreateTemplateCall($call, $classReflection, $classReflection)
					|| $this->onAnUntypedReceiver($call, $classReflection)
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the call is a createTemplate() on a receiver only the trace can type (a parameter, a local) or none can,
	 * left to the trace.
	 *
	 * @param MethodCall|StaticCall $call
	 */
	private function onAnUntypedReceiver(Node $call, ClassReflection $classReflection): bool
	{
		return $call instanceof MethodCall
			&& $call->name instanceof Identifier
			&& strtolower($call->name->toString()) === strtolower(self::CREATE_TEMPLATE_METHOD)
			&& $this->recognizer->classOfReceiverExpr($call->var, $classReflection, $classReflection) === null;
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function appAncestorChain(ClassReflection $classReflection): array
	{
		$chain = [$classReflection];
		$current = $classReflection;

		while (true) {
			$parent = $current->getParentClass();
			if ($parent === null) {
				break;
			}

			$parentFile = $parent->getFileName();
			if ($parentFile === null || !$this->isUnderAppRoot($parentFile)) {
				break;
			}

			$chain[] = $parent;
			$current = $parent;
		}

		return $chain;
	}

	/**
	 * The traits the class itself uses and the traits those use, not its parents' traits: each ancestor of the chain
	 * walks its own with the right lexical class.
	 *
	 * @return array<string, ClassReflection>
	 */
	private static function usedTraits(ClassReflection $class): array
	{
		$traits = [];
		$queue = $class->getTraits();
		while ($queue !== []) {
			$trait = array_pop($queue);
			if (isset($traits[$trait->getName()])) {
				continue;
			}

			$traits[$trait->getName()] = $trait;
			foreach ($trait->getTraits() as $nested) {
				$queue[] = $nested;
			}
		}

		return $traits;
	}

	/**
	 * The methods of the class the trace ran that may name its template class: first-party ones and the resolved
	 * createTemplate(), nearest first.
	 *
	 * @return list<array{ClassMethod, ClassReflection}> in the order of the class chain, then of the files and lines
	 */
	private function runBodies(ClassReflection $entryClass): array
	{
		$depth = [];
		foreach ($this->appAncestorChain($entryClass) as $index => $ancestor) {
			$depth[$ancestor->getName()] = $index;
		}

		$createTemplate = $this->calls->nativeMethodOn($entryClass, self::CREATE_TEMPLATE_METHOD);
		$bodies = [];
		foreach ($this->tracer->getBodies() as [$node, $declaringClass, $file]) {
			$resolvedCreate = $createTemplate !== null
				&& $node->name->toString() === $createTemplate->getName()
				&& $createTemplate->getFileName() === $file
				&& $createTemplate->getStartLine() === $node->getStartLine();
			if (!$this->isUnderAppRoot($file) && !$resolvedCreate) {
				continue;
			}

			$bodies[] = [$depth[$declaringClass->getName()] ?? count(
				$depth,
			), $file, $node->getStartLine(), $node, $declaringClass];
		}

		usort($bodies, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
		$ordered = [];
		foreach ($bodies as [, , , $node, $declaringClass]) {
			$ordered[] = [$node, $declaringClass];
		}

		return $ordered;
	}

	/**
	 * The view a dispatch method name gives: Nette upper-cases the first character of the suffix, so a lowercase or
	 * absent one never dispatches.
	 *
	 * @return string|null null for a name that is no dispatch method of the prefix
	 */
	private static function dispatchSuffixOf(string $name, string $prefix): ?string
	{
		$prefixLength = strlen($prefix);
		if (strlen($name) <= $prefixLength || strncmp($name, $prefix, $prefixLength) !== 0) {
			return null;
		}

		$first = $name[$prefixLength];
		if (($first < 'A' || $first > 'Z') && ($first < '0' || $first > '9')) {
			return null;
		}

		return lcfirst((string) substr($name, $prefixLength));
	}

	/**
	 * Whether no action, render or signal method, a library's included, may answer a request of the presenter.
	 */
	private static function answersByItsTemplateOnly(ClassReflection $classReflection): bool
	{
		if ($classReflection->isAbstract()) {
			return false;
		}

		foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
			foreach ([self::ACTION_METHOD_PREFIX, self::RENDER_METHOD_PREFIX, 'handle'] as $prefix) {
				if ($method->isPublic() && self::dispatchSuffixOf($method->getName(), $prefix) !== null) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * @return list<array{view: string, site: array{file: string, line: int}, method: string}>
	 */
	private function methodDerivedViewSeeds(ClassReflection $classReflection): array
	{
		$seeds = [];
		foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
			if (!$method->isPublic() || $method->isStatic() || $method->isAbstract()) {
				continue;
			}

			$name = $method->getName();
			$view = self::dispatchSuffixOf($name, self::ACTION_METHOD_PREFIX)
				?? self::dispatchSuffixOf($name, self::RENDER_METHOD_PREFIX);
			$file = $view === null ? false : $method->getFileName();
			if ($view === null || $file === false || !$this->isUnderAppRoot($file)) {
				continue;
			}

			$startLine = $method->getStartLine();

			$seeds[] = [
				'view' => $view,
				'site' => ['file' => $file, 'line' => $startLine === false ? 0 : $startLine],
				'method' => $name,
			];
		}

		return $seeds;
	}

	/**
	 * @param ViewEntry|null $existing
	 * @param Certainty::HAPPENS|Certainty::MAYBE $certainty
	 * @param list<array{file: string, line: int}> $sites
	 * @param list<MutationFact|string> $sources
	 * @return ViewEntry
	 */
	private static function mergedViewEntry(?array $existing, string $certainty, array $sites, array $sources): array
	{
		if ($existing === null) {
			return ['certainty' => $certainty, 'sites' => $sites, 'sources' => $sources];
		}

		// Any definite deriver settles membership of the name in the set, unlike the certainty of a write.
		return [
			'certainty' => $existing['certainty'] === Certainty::HAPPENS ? Certainty::HAPPENS : $certainty,
			'sites' => array_merge($existing['sites'], $sites),
			'sources' => array_merge($existing['sources'], $sources),
		];
	}

	/**
	 * @param list<string> $readSet
	 */
	private function conventionReturnPath(
		ClassReflection $entryClass,
		string $methodName,
		string $siteFile,
		int $siteLine,
		array &$readSet
	): ?string
	{
		$holder = $this->conventionHolder($entryClass, $methodName, $siteFile, $siteLine);
		if ($holder === null) {
			return null;
		}

		$native = $holder->getNativeReflection();
		if (!$native->hasMethod($methodName)) {
			return null;
		}

		$method = $native->getMethod($methodName);
		$file = $method->getFileName();
		$line = $method->getStartLine();
		if ($method->isAbstract() || $file === false || $line === false) {
			return null;
		}

		if (!in_array($file, $readSet, true)) {
			$readSet[] = $file;
		}

		$node = $this->summaries->methodNode(
			$file,
			$line,
			CallResolver::bodyName($method),
			$method->getDeclaringClass()->getName(),
		);
		$return = $node !== null && $node->stmts !== null && count($node->stmts) === 1 ? $node->stmts[0] : null;
		if (!$return instanceof Return_ || $return->expr === null) {
			return null;
		}

		return $this->recognizer->resolveLiteralPath($return->expr, $file);
	}

	/**
	 * The class `$this` of the `setFile()` site resolves the method on.
	 *
	 * @return ClassReflection|null null where the site's class is not known or a subclass of it may override the method
	 */
	private function conventionHolder(
		ClassReflection $entryClass,
		string $methodName,
		string $siteFile,
		int $siteLine
	): ?ClassReflection
	{
		$siteClass = null;
		foreach ($this->summaries->methodNodes($siteFile) as [$node, $class]) {
			if ($node->getStartLine() <= $siteLine && $siteLine <= $node->getEndLine()) {
				$siteClass = $class;
			}
		}

		if ($siteClass === null || !$this->reflectionProvider->hasClass($siteClass)) {
			return null; // @codeCoverageIgnore a convention site is a call on `$this`, which a method of a declared class holds
		}

		$site = $this->reflectionProvider->getClass($siteClass);
		$private = $site->hasNativeMethod($methodName) && $site->getNativeMethod($methodName)->isPrivate();
		if ($site->isTrait() || $site->getName() === $entryClass->getName() || $entryClass->isSubclassOfClass($site)) {
			return $private && !$site->isTrait() ? $site : $entryClass;
		}

		$final = $site->isFinalByKeyword()
			|| ($site->hasNativeMethod($methodName) && $site->getNativeMethod($methodName)->isFinalByKeyword()->yes());

		return $private || $final ? $site : null;
	}

	private function isUnderAppRoot(string $file): bool
	{
		return $this->boundary->isFirstParty($file);
	}

}
