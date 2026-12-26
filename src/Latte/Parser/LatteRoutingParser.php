<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Parser;

use Nette\IOException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRefResolver;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use OriPhpstan\Nette\Latte\Customs\HarvestProblemReporter;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\DeclarationConsistencyChecker;
use OriPhpstan\Nette\Latte\Includes\EdgeFingerprint;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\IncludeContractChecker;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\ProviderAvailabilityChecker;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TagAvailabilityChecker;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Includes\VarTypePlacementChecker;
use OriPhpstan\Nette\Latte\Postprocess\AnalysisPipeline;
use OriPhpstan\Nette\Latte\Postprocess\DependencyEdgeEmitter;
use OriPhpstan\Nette\Latte\Postprocess\DiagnosticMaterializer;
use OriPhpstan\Nette\Latte\Postprocess\RichAttributeDecorator;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function preg_replace;
use function sha1;
use function sort;
use const SORT_STRING;

final class LatteRoutingParser implements Parser
{

	private Parser $delegate;

	private LatteVersionAdapterAccessor $adapterAccessor;

	private AnalysisPipeline $pipeline;

	private ContextResolver $contextResolver;

	private IncludeContractChecker $contractChecker;

	private DeclarationConsistencyChecker $consistencyChecker;

	private TemplateEdgeIndex $edgeIndex;

	private SiteScopeStore $siteScopeStore;

	private RichAttributeDecorator $richAttributeDecorator;

	private string $projectRoot;

	private bool $enabled;

	private bool $narrowingEnabled;

	private ?DiscoveryRefResolver $discoveryRefResolver;

	private ?FactoryProvidedVars $factoryProvidedVars;

	private ?ProviderAvailabilityChecker $providerAvailabilityChecker;

	private ?TagAvailabilityChecker $tagAvailabilityChecker;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	private ?HarvestProblemReporter $harvestProblemReporter;

	private ?OpenQuestions $questions;

	/** @var array<string, array<Stmt>> */
	private array $parsedFiles = [];

	/**
	 * Re-entrancy guard: the files being parsed, each with its compiled PHP source once there is one, which answers
	 * a nested parse of the same file.
	 *
	 * @var array<string, string|null>
	 */
	private array $parsingFiles = [];

	/** @var array<string, Declarations|null> */
	private array $declarationsCache = [];

	private FileReplacement $replacement;

	public function __construct(
		Parser $delegate,
		LatteVersionAdapterAccessor $adapterAccessor,
		AnalysisPipeline $pipeline,
		ContextResolver $contextResolver,
		IncludeContractChecker $contractChecker,
		DeclarationConsistencyChecker $consistencyChecker,
		TemplateEdgeIndex $edgeIndex,
		SiteScopeStore $siteScopeStore,
		RichAttributeDecorator $richAttributeDecorator,
		string $projectRoot,
		bool $enabled,
		bool $narrowingEnabled,
		?DiscoveryRefResolver $discoveryRefResolver = null,
		?FactoryProvidedVars $factoryProvidedVars = null,
		?ProviderAvailabilityChecker $providerAvailabilityChecker = null,
		?BootstrapFilesLoader $bootstrapFilesLoader = null,
		?HarvestProblemReporter $harvestProblemReporter = null,
		?TagAvailabilityChecker $tagAvailabilityChecker = null,
		?OpenQuestions $questions = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->questions = $questions;
		$this->tagAvailabilityChecker = $tagAvailabilityChecker;
		$this->delegate = $delegate;
		$this->adapterAccessor = $adapterAccessor;
		$this->pipeline = $pipeline;
		$this->contextResolver = $contextResolver;
		$this->contractChecker = $contractChecker;
		$this->consistencyChecker = $consistencyChecker;
		$this->edgeIndex = $edgeIndex;
		$this->siteScopeStore = $siteScopeStore;
		$this->richAttributeDecorator = $richAttributeDecorator;
		$this->projectRoot = $projectRoot;
		$this->enabled = $enabled;
		$this->narrowingEnabled = $narrowingEnabled;
		$this->discoveryRefResolver = $discoveryRefResolver;
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->providerAvailabilityChecker = $providerAvailabilityChecker;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
		$this->harvestProblemReporter = $harvestProblemReporter;
	}

	/**
	 * @return array<Stmt>
	 */
	public function parseFile(string $file): array
	{
		if (TemplatePath::is($file)) {
			if (!$this->enabled) {
				return [];
			}

			if (array_key_exists($file, $this->parsedFiles)) {
				return $this->parsedFiles[$file];
			}

			if (array_key_exists($file, $this->parsingFiles)) {
				$inProgressPhpSource = $this->parsingFiles[$file];

				return $inProgressPhpSource === null
					? []
					: $this->delegate->parseString($inProgressPhpSource);
			}

			$this->parsingFiles[$file] = null;

			try {
				return $this->parsedFiles[$file] = $this->parseLatteFile($file);
			} finally {
				unset($this->parsingFiles[$file]);
			}
		}

		if ($this->questions !== null) {
			$this->questions->computing('php parse');
		}

		return $this->delegate->parseFile($file);
	}

	/**
	 * @return array<Stmt>
	 */
	public function parseString(string $sourceCode): array
	{
		return $this->delegate->parseString($sourceCode);
	}

	/**
	 * @return array<Stmt>
	 */
	private function parseLatteFile(string $file): array
	{
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		try {
			$source = FileSystem::read($file);
		} catch (IOException $e) {
			return [];
		}

		if ($this->questions !== null) {
			$this->questions->computing('template parse');
		}

		$relativePath = ProjectRelativePath::relativize(
			$this->projectRoot,
			$this->replacement->toProject($file),
		);
		$className = TemplateClassName::forPath($relativePath);

		$template = $this->adapterAccessor->get()->compile($source, $className, $relativePath);
		$compiled = $template->getResult();
		// Everything below can reach the ReflectionProvider and re-enter this parse for the same file.
		$this->parsingFiles[$file] = $compiled->getPhpSource();
		$declarations = $template->getFacts()->getDeclarations();
		$this->declarationsCache[$relativePath] = $declarations;
		$stmts = $this->pipeline->process(
			$compiled,
			$declarations,
			$this->contextResolver->contextFor($relativePath),
			$relativePath,
			$this->contextResolver->blockContextsFor($relativePath),
		);
		$edgeDiagnostics = $this->contractChecker->check(
			$relativePath,
			$this->contextResolver->outgoingContextFor($relativePath),
			$this->pipeline->getGuardedBlocks(),
		);
		$consistencyDiagnostics = $this->consistencyChecker->check($declarations, $file, $relativePath);
		$providerDiagnostics = $this->providerAvailabilityChecker !== null
			? $this->providerAvailabilityChecker->check($relativePath, $this->pipeline->getProviderMacroSites())
			: [];
		$placementDiagnostics = (new VarTypePlacementChecker())->check($declarations);
		$harvestDiagnostics = $this->harvestProblemReporter !== null
			? $this->harvestProblemReporter->diagnosticsFor($relativePath)
			: [];
		$diagnostics = array_merge(
			$this->pipeline->getDiagnostics(),
			$edgeDiagnostics,
			$consistencyDiagnostics,
			$providerDiagnostics,
			$placementDiagnostics,
			$harvestDiagnostics,
		);
		if ($this->tagAvailabilityChecker !== null) {
			$diagnostics = $this->tagAvailabilityChecker->adjust($relativePath, $diagnostics, $compiled->getTagUses());
		}

		$materialized = self::markedAsApi(
			(new DiagnosticMaterializer())->materialize($stmts, $diagnostics, $className),
			$className,
		);

		// A failed compile gives a stand-in class with nothing to tie to its neighbours.
		if ($compiled->getPhpSource() === null || $stmts === []) {
			return $this->richAttributeDecorator->decorate($materialized);
		}

		$emitter = new DependencyEdgeEmitter();

		$facts = $this->edgeIndex->factsFor($file);
		$siteScopeSliceHash = $this->narrowingEnabled
			? $this->siteScopeStore->sliceHash($relativePath, sha1($source))
			: SiteScopeStore::emptySliceHash();
		// PHPStan propagates a change one hop only, so every transitively reachable class needs a direct edge here.
		$reachableTemplateTypeClasses = $this->reachableTemplateTypeClasses($relativePath);
		$scopeClasses = $this->scopeClasses($relativePath, $reachableTemplateTypeClasses);
		$withFingerprint = $emitter->emitFingerprint(
			$materialized,
			EdgeFingerprint::compute(
				$this->edgeIndex->outgoingSites($relativePath),
				$facts->getTopLevelVars(),
				$facts->getTopLevelDefaults(),
				$siteScopeSliceHash,
				$this->templateTypeVars($scopeClasses),
			),
		);

		$emitted = $emitter->emit($withFingerprint, $this->neighborRelPaths($relativePath));
		$emitted = $emitter->emitSliceRefs(
			$emitted,
			$this->narrowingEnabled ? $this->incomingIncluderRelsWithSlice($relativePath) : [],
		);
		$emitted = $emitter->emitArgumentCallRefs($emitted, $this->contextResolver->argumentCallClasses($relativePath));
		$emitted = $emitter->emitTemplateTypeRef(
			$emitted,
			$scopeClasses,
			$this->edgeIndex->getTemplateClassProperties(),
		);
		if ($this->discoveryRefResolver !== null) {
			$emitted = $emitter->emitDiscoveryRefs(
				$emitted,
				$this->discoveryRefResolver->refClassNamesFor($relativePath),
			);
		}

		return $this->richAttributeDecorator->decorate($emitted);
	}

	/**
	 * The merged public properties of the classes, a later class winning a name; an unknown class adds nothing.
	 *
	 * @param list<string> $templateTypeClasses
	 * @return array<string, string>
	 */
	private function templateTypeVars(array $templateTypeClasses): array
	{
		$vars = [];
		foreach ($templateTypeClasses as $templateTypeClass) {
			foreach ($this->edgeIndex->getTemplateClassProperties()->of($templateTypeClass) ?? [] as $name => $type) {
				$vars[$name] = $type;
			}
		}

		return $vars;
	}

	/**
	 * The factory-provided template classes, then the reachable `{templateType}` classes, so a declared one wins in
	 * `templateTypeVars()`.
	 *
	 * @param list<string> $reachableTemplateTypeClasses
	 * @return list<string>
	 */
	private function scopeClasses(string $relativePath, array $reachableTemplateTypeClasses): array
	{
		if ($this->factoryProvidedVars === null) {
			return $reachableTemplateTypeClasses;
		}

		$classes = [];
		foreach ($this->factoryProvidedVars->templateClassesFor($relativePath) as $className) {
			$classes[$className] = true;
		}

		foreach ($reachableTemplateTypeClasses as $className) {
			$classes[$className] = true;
		}

		return array_keys($classes);
	}

	/**
	 * Every `{templateType}` class of the file and of its static, existing include targets, transitively.
	 *
	 * @return list<string>
	 */
	private function reachableTemplateTypeClasses(string $relativePath): array
	{
		$visited = [];
		$classes = [];
		$this->collectTemplateTypeClasses($relativePath, $visited, $classes);

		return array_keys($classes);
	}

	/**
	 * @param array<string, true> $visited
	 * @param array<string, true> $classes
	 */
	private function collectTemplateTypeClasses(string $relativePath, array &$visited, array &$classes): void
	{
		if (isset($visited[$relativePath])) {
			return;
		}

		$visited[$relativePath] = true;

		$declarations = $this->declarationsFor($relativePath);
		$templateTypeClass = $declarations !== null ? $declarations->getTemplateTypeClass() : null;
		if ($templateTypeClass !== null) {
			$classes[$templateTypeClass] = true;
		}

		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			$resolvedPath = $site->getResolvedPath();
			if ($resolvedPath === null || !$this->edgeIndex->targetExists($site)) {
				continue;
			}

			$this->collectTemplateTypeClasses($resolvedPath, $visited, $classes);
		}
	}

	private function declarationsFor(string $relativePath): ?Declarations
	{
		if (array_key_exists($relativePath, $this->declarationsCache)) {
			return $this->declarationsCache[$relativePath];
		}

		try {
			$source = FileSystem::read(
				$this->replacement->toAnalysed($this->projectRoot . '/' . $relativePath),
			);
		} catch (IOException $e) { // @codeCoverageIgnore a template the edge index saw vanishing during the analysis
			return $this->declarationsCache[$relativePath] = null; // @codeCoverageIgnore a template the edge index saw vanishing during the analysis
		}

		return $this->declarationsCache[$relativePath] = $this->adapterAccessor->get()
			->extractFacts($source, $relativePath)
			->getDeclarations();
	}

	/**
	 * @return list<string>
	 */
	private function neighborRelPaths(string $relativePath): array
	{
		$neighbors = [];

		foreach ($this->edgeIndex->incomingEdges($relativePath) as $edge) {
			// Its includer is a renderer class, referenced by emitDiscoveryRefs() instead; an outside template has no class.
			if (
				$edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY
				|| $this->edgeIndex->isOutside($edge['includer'])
			) {
				continue;
			}

			$neighbors[$edge['includer']] = true;
		}

		foreach ($this->edgeIndex->outgoingSites($relativePath) as $site) {
			$resolvedPath = $site->getResolvedPath();
			if ($resolvedPath !== null && $this->edgeIndex->targetExists($site)) {
				$neighbors[$resolvedPath] = true;
			}
		}

		// This template reads its auto-layout's blocks.
		foreach ($this->edgeIndex->autoLayoutAncestors($relativePath) as $layoutRel) {
			$neighbors[$layoutRel] = true;
		}

		$relPaths = array_keys($neighbors);
		sort($relPaths, SORT_STRING);

		return $relPaths;
	}

	/**
	 * The includers whose slice, overlaid into this file's contexts, exists on disk.
	 *
	 * @return list<string>
	 */
	private function incomingIncluderRelsWithSlice(string $relativePath): array
	{
		$rels = [];

		foreach ($this->edgeIndex->incomingEdges($relativePath) as $edge) {
			if ($edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY) {
				continue;
			}

			$includerRel = $edge['includer'];
			if ($this->siteScopeStore->hasSlice($includerRel)) {
				$rels[$includerRel] = true;
			}
		}

		$relPaths = array_keys($rels);
		sort($relPaths, SORT_STRING);

		return $relPaths;
	}

	/**
	 * Marks the compiled class `@api`: its members run only through Latte's runtime dispatch.
	 *
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	private static function markedAsApi(array $stmts, string $className): array
	{
		$class = (new NodeFinder())->findFirst(
			$stmts,
			static fn (Node $node): bool => $node instanceof Stmt\Class_
				&& $node->name !== null
				&& $node->name->toString() === $className,
		);
		if (!$class instanceof Stmt\Class_) {
			return $stmts; // @codeCoverageIgnore the compiled code and the stand-in of a failed compile declare the class
		}

		$doc = $class->getDocComment();
		$class->setDocComment(new Doc(
			$doc === null ? "/**\n * @api\n */" : (string) preg_replace('~\s*\*/$~', "\n * @api\n */", $doc->getText()),
		));

		return $stmts;
	}

}
