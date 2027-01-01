<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Compile\CompileResult;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Compile\GeneratedSyntaxCheck;
use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\RenderTimeCustoms;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\AttrShellEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\BlockDispatchEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\CaptureEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\ControlFlowEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\DevTagEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\EscapingEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\FormsMacroEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\IteratorEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\PrologEliminator;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\UiMacroEliminator;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeTraverser;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Php\PhpVersion;
use function array_key_exists;
use function array_merge;
use function strpos;
use function strtolower;
use function substr;
use const PHP_VERSION_ID;

final class AnalysisPipeline
{

	private Parser $phpParser;

	private LatteVersionAdapterAccessor $adapterAccessor;

	private ?CustomsHarvester $harvester;

	private ?FilterTable $filterTable = null;

	private ?FunctionTable $functionTable = null;

	private EdgeAnchorInjector $edgeAnchorInjector;

	private DeclarationInjector $declarationInjector;

	private ?TemplateTypeCustoms $templateTypeCustoms;

	/** @var array<Diagnostic> */
	private array $lastDiagnostics = [];

	/** @var list<array{macro: string, provider: string, line: int}> */
	private array $lastProviderMacroSites = [];

	/** @var array<string, array<int, true>> */
	private array $lastGuardedBlocks = [];

	private ProviderMacroScanner $providerMacroScanner;

	private bool $narrowingEnabled;

	private bool $providerScanEnabled;

	private ?RenderTimeCustoms $renderTimeCustoms;

	/** @var array<string, ClosureExpr|null> */
	private array $stubs = [];

	private ?PhpVersion $phpVersion;

	public function __construct(
		Parser $phpParser,
		LatteVersionAdapterAccessor $adapterAccessor,
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		CapturedOverlay $capturedOverlay,
		TypeDescriptionUnion $typeUnion,
		bool $narrowingEnabled,
		?CustomsHarvester $harvester = null,
		?TemplateTypeCustoms $templateTypeCustoms = null,
		bool $includeIsolation = false,
		bool $providerScanEnabled = true,
		?RenderTimeCustoms $renderTimeCustoms = null,
		?PhpVersion $phpVersion = null
	)
	{
		$this->renderTimeCustoms = $renderTimeCustoms;
		$this->phpVersion = $phpVersion;
		$this->phpParser = $phpParser;
		$this->adapterAccessor = $adapterAccessor;
		$this->templateTypeCustoms = $templateTypeCustoms;
		$this->harvester = $harvester;

		$this->edgeAnchorInjector = new EdgeAnchorInjector(
			$edgeIndex,
			$universe,
			$phpParser,
			$includeIsolation,
		);
		$this->declarationInjector = new DeclarationInjector(
			$phpParser,
			$edgeIndex,
			$universe,
			$capturedOverlay,
			$typeUnion,
		);
		$this->providerMacroScanner = new ProviderMacroScanner();
		$this->narrowingEnabled = $narrowingEnabled;
		$this->providerScanEnabled = $providerScanEnabled;
	}

	/**
	 * @param array<string, TemplateContext> $blockContexts
	 * @return array<Stmt>
	 */
	public function process(
		CompileResult $compiled,
		Declarations $declarations,
		?TemplateContext $context = null,
		string $relativePath = '',
		array $blockContexts = []
	): array
	{
		$this->lastDiagnostics = [];
		$this->lastProviderMacroSites = [];
		$this->lastGuardedBlocks = [];
		$phpSource = $compiled->getPhpSource();
		if ($phpSource === null) {
			$this->lastDiagnostics = $compiled->getDiagnostics();

			return [];
		}

		return $this->processParsedStatements(
			$phpSource,
			$declarations,
			$compiled->getDiagnostics(),
			$context,
			$relativePath,
			$blockContexts,
		);
	}

	/**
	 * @param array<string, TemplateContext> $blockContexts
	 */
	public function dump(
		CompileResult $compiled,
		Declarations $declarations,
		?TemplateContext $context = null,
		string $relativePath = '',
		array $blockContexts = []
	): string
	{
		$this->lastDiagnostics = [];
		$this->lastProviderMacroSites = [];
		$this->lastGuardedBlocks = [];
		$phpSource = $compiled->getPhpSource();
		if ($phpSource === null) {
			$this->lastDiagnostics = $compiled->getDiagnostics();

			return '';
		}

		$stmts = $this->processParsedStatements(
			$phpSource,
			$declarations,
			$compiled->getDiagnostics(),
			$context,
			$relativePath,
			$blockContexts,
		);
		$printer = new Standard();

		return $printer->prettyPrintFile($stmts);
	}

	/**
	 * @return array<Diagnostic> compile-time and unknown filter/function diagnostics of the most recent process()/dump()
	 */
	public function getDiagnostics(): array
	{
		return $this->lastDiagnostics;
	}

	/**
	 * @return list<array{macro: string, provider: string, line: int}> provider macro sites of the most recent
	 *     process()/dump(), empty when the provider scan is disabled
	 */
	public function getProviderMacroSites(): array
	{
		return $this->lastProviderMacroSites;
	}

	/**
	 * @return array<string, array<int, true>> block name => line of each block render a block-existence check guards,
	 *     from the most recent process()
	 */
	public function getGuardedBlocks(): array
	{
		return $this->lastGuardedBlocks;
	}

	private function filterTable(): FilterTable
	{
		if ($this->filterTable === null) {
			$adapter = $this->adapterAccessor->get();
			$this->filterTable = new FilterTable(
				$adapter->defaultCallables(),
				$this->harvested(),
				$adapter->family()->latteLine !== ShapeFamily::LATTE_2,
			);
		}

		return $this->filterTable;
	}

	private function functionTable(): FunctionTable
	{
		if ($this->functionTable === null) {
			$adapter = $this->adapterAccessor->get();
			$this->functionTable = new FunctionTable(
				$adapter->defaultCallables(),
				$this->harvested(),
				$adapter->family()->latteLine !== ShapeFamily::LATTE_2,
			);
		}

		return $this->functionTable;
	}

	/**
	 * @return array{RenderTimeCallableSet, RenderTimeCallableSet}
	 */
	private function renderTimeSets(string $relativePath): array
	{
		$customs = $this->renderTimeCustoms;
		if ($customs === null || $relativePath === '') {
			return [RenderTimeCallableSet::none(), RenderTimeCallableSet::none()];
		}

		$caseSensitive = $this->adapterAccessor->get()->family()->latteLine !== ShapeFamily::LATTE_2;
		$bare = $this->adapterAccessor->get()->bareEngineCallables();
		$filters = $customs->filtersFor($relativePath);
		$functions = $customs->functionsFor($relativePath);

		return [
			new RenderTimeCallableSet(
				$this->renderTimeEntries($filters),
				$customs->openFilterSitesFor($relativePath),
				$caseSensitive,
				null,
				$customs->witnessesFor('filter', $relativePath),
				$customs->lateFor('filter', $relativePath),
				static fn (string $name): ?array => isset($bare['filter'][strtolower($name)])
					? null
					: $customs->availability('filter', $relativePath, $name, true),
				$this->renderTimeVariants($filters),
				static fn (string $name): ?string => $customs->anywhere('filter', $name, $caseSensitive),
			),
			new RenderTimeCallableSet(
				$this->renderTimeEntries($functions),
				$customs->openFunctionSitesFor($relativePath),
				$caseSensitive,
				Closure::fromCallable([$customs, 'functionExists']),
				$customs->witnessesFor('function', $relativePath),
				$customs->lateFor('function', $relativePath),
				static fn (string $name): ?array => isset($bare['function'][strtolower($name)])
					? null
					: $customs->availability('function', $relativePath, $name, true),
				$this->renderTimeVariants($functions),
				static fn (string $name): ?string => $customs->anywhere('function', $name, $caseSensitive),
			),
		];
	}

	/**
	 * @param array<string, CallableFact> $facts
	 * @return array<string, array{string, string, bool, bool, ClosureExpr|null}>
	 */
	private function renderTimeEntries(array $facts): array
	{
		$entries = [];
		foreach ($facts as $name => $fact) {
			$entries[$name] = $this->renderTimeEntry($fact);
		}

		return $entries;
	}

	/**
	 * @param array<string, CallableFact> $facts
	 * @return array<string, list<array{array{string, string, bool, bool, ClosureExpr|null}, list<string>}>>
	 */
	private function renderTimeVariants(array $facts): array
	{
		$variants = [];
		foreach ($facts as $name => $fact) {
			foreach ($fact->getVariants() as $variant) {
				$variants[$name][] = [
					$this->renderTimeEntry(new CallableFact(
						$fact->getName(),
						$variant['kind'],
						$variant['target'],
						$variant['contentAware'],
						$fact->getCertainty(),
						[],
					)),
					$variant['renderers'],
				];
			}
		}

		return $variants;
	}

	/**
	 * @return array{string, string, bool, bool, ClosureExpr|null}
	 */
	private function renderTimeEntry(CallableFact $fact): array
	{
		$untyped = [Helpers::class, 'untypedFilter', false, true, null];
		$target = $fact->getTarget();
		switch ($fact->getKind()) {
			case CallableFact::KIND_STATIC:
			case CallableFact::KIND_INSTANCE:
				$pos = strpos($target, '::');
				if ($pos === false) {
					return $untyped; // @codeCoverageIgnore a static or instance fact names its target as Class::method
				}

				return [
					substr($target, 0, $pos),
					substr($target, $pos + 2),
					$fact->isContentAware(),
					$fact->getKind() === CallableFact::KIND_STATIC,
					null,
				];
			case CallableFact::KIND_FUNCTION:
				return ['', $target, $fact->isContentAware(), true, null];
			case CallableFact::KIND_STUB:
				$stub = $this->stub($target);

				return $stub === null ? $untyped : ['', '', $fact->isContentAware(), true, $stub];
			default:
				return $untyped;
		}
	}

	private function stub(string $source): ?ClosureExpr
	{
		if (!array_key_exists($source, $this->stubs)) {
			$stmts = $this->phpParser->parseString('<?php ' . $source . ';');
			$stmt = $stmts[0] ?? null;
			$this->stubs[$source] = $stmt instanceof Expression && $stmt->expr instanceof ClosureExpr
				? $stmt->expr
				: null;
		}

		return $this->stubs[$source];
	}

	private function harvested(): HarvestedCustoms
	{
		return $this->harvester !== null ? $this->harvester->harvest() : HarvestedCustoms::empty();
	}

	/**
	 * @param array<Diagnostic> $compileDiagnostics
	 * @param array<string, TemplateContext> $blockContexts
	 * @return array<Stmt>
	 */
	private function processParsedStatements(
		string $phpSource,
		Declarations $declarations,
		array $compileDiagnostics,
		?TemplateContext $context,
		string $relativePath,
		array $blockContexts
	): array
	{
		$adapter = $this->adapterAccessor->get();
		try {
			$stmts = $this->phpParser->parseString($phpSource);
		} catch (ParserErrorsException $e) {
			$version = $this->phpVersion ?? new PhpVersion(PHP_VERSION_ID);
			$diagnostic = GeneratedSyntaxCheck::newerSyntax(
				$phpSource,
				$adapter->lineMarkerPattern(),
				$version->getMajorVersionId(),
				$version->getMinorVersionId(),
			);
			if ($diagnostic === null) {
				throw $e; // @codeCoverageIgnore the analysed version's grammar rejects what PHPStan's parser rejects
			}

			$this->lastDiagnostics = [$diagnostic];

			return [];
		}

		$lineMapper = new LineMapper($adapter->lineMarkerPattern());
		$lineMapper->remap($stmts, $lineMapper->buildMap($phpSource));
		$this->lastGuardedBlocks = (new GuardedBlockScanner())->scan($stmts);

		$injectorDiagnostics = $this->declarationInjector->inject(
			$stmts,
			$declarations,
			$adapter->family(),
			$context,
			$relativePath,
			$blockContexts,
		);

		// Before the eliminators: BlockDispatchEliminator drops the snippetDriver shell a {snippet} site is read from.
		$providerMacroSites = $this->providerScanEnabled ? $this->providerMacroScanner->scanRaw($stmts) : [];

		// php-parser calls leaveNode() in reverse registration order and a replacing leaveNode() hides the node from
		// the visitors left, so the eliminators of one traverser must match disjoint shapes.
		$family = $adapter->family();
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new PrologEliminator($family));
		$traverser->addVisitor(new EscapingEliminator($family));
		$traverser->addVisitor(new IteratorEliminator($family));
		$traverser->addVisitor(new ControlFlowEliminator($family));
		$traverser->addVisitor(new DevTagEliminator($family));
		$traverser->addVisitor(new CaptureEliminator($family));
		$traverser->addVisitor(new AttrShellEliminator($family));
		$traverser->addVisitor(new UiMacroEliminator($family));
		$traverser->addVisitor(new FormsMacroEliminator($family));
		$traverser->addVisitor(new BlockDispatchEliminator($family));

		/** @var array<Stmt> $processed */
		$processed = $traverser->traverse($stmts);
		FormTagMarker::mark($processed);
		FormCheckMarker::mark($processed, new TagReadMarker());

		// After the eliminators: FormsMacroEliminator has told {form x} apart from {form $var} by then.
		$this->lastProviderMacroSites = $this->providerScanEnabled
			? array_merge($providerMacroSites, $this->providerMacroScanner->scanForms($processed))
			: [];

		// After every eliminator: FilterRewriter needs the shapes CaptureEliminator normalizes.
		[$renderTimeFilters, $renderTimeFunctions] = $this->renderTimeSets($relativePath);
		$filterDiagnostics = (new FilterRewriter($family))->rewrite(
			$processed,
			$this->filterTable(),
			$this->functionTable(),
			$declarations->getTemplateTypeClass(),
			$this->templateTypeCustoms,
			$renderTimeFilters,
			$renderTimeFunctions,
		);
		$this->lastDiagnostics = array_merge($compileDiagnostics, $injectorDiagnostics, $filterDiagnostics);

		// Last: the anchors need the settled shape of main().
		if ($this->narrowingEnabled) {
			$this->edgeAnchorInjector->inject($processed, $relativePath, $context);
		}

		// After the anchors: an edge manifest names the variables an included target reads here.
		$pruned = (new ImplicitBindingPruner())->prune($processed);
		LineMapper::complete($pruned);

		return $pruned;
	}

}
