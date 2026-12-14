<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_values;
use function count;
use function ksort;
use function sort;
use function sprintf;
use function strpos;
use const SORT_STRING;

final class ContextResolver
{

	private const DEPTH_CAP = 16;

	private const FACTORY_PROVENANCE_PREFIX = 'factory:';

	private const RENDERER_PROVENANCE = 'renderer:php';

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	private ArgTyper $argTyper;

	private DeclaredVarsResolver $declaredVarsResolver;

	private CapturedOverlay $capturedOverlay;

	private ?FactoryProvidedVars $factoryProvidedVars;

	private ?RendererVariables $rendererVariables;

	private ?OrphanTemplates $orphans;

	private MentionedVariables $mentioned;

	private bool $includeIsolation;

	/** @var array<string, list<TemplateContext>> */
	private array $memo = [];

	/** @var array<string, true> */
	private array $stack = [];

	/** @var array<string, string>|null */
	private ?array $relativeToAbsolute = null;

	/** @var array<string, array{includer: string, latteLine: int, target: string}> */
	private array $cutEdges = [];

	/** @var array<string, array{includer: string, latteLine: int, target: string}> */
	private array $depthCapCuts = [];

	public function __construct(
		TemplateEdgeIndex $index,
		LatteUniverse $universe,
		CapturedOverlay $capturedOverlay,
		bool $includeIsolation = false,
		?FactoryProvidedVars $factoryProvidedVars = null,
		?RendererVariables $rendererVariables = null,
		?OrphanTemplates $orphans = null
	)
	{
		$this->orphans = $orphans;
		$this->index = $index;
		$this->universe = $universe;
		$this->argTyper = new ArgTyper($index->getAdapterAccessor(), $index->getTemplateClassProperties());
		$this->declaredVarsResolver = new DeclaredVarsResolver($index);
		$this->capturedOverlay = $capturedOverlay;
		$this->includeIsolation = $includeIsolation;
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->rendererVariables = $rendererVariables;
		$this->mentioned = new MentionedVariables($index, $universe);
	}

	/**
	 * @return list<TemplateContext>
	 */
	public function contextsFor(string $projectRelativePath): array
	{
		return $this->resolveContexts($projectRelativePath);
	}

	// The classes whose declared method returns typed an unpacked or key argument of an edge reaching this template,
	// at any include hop above it: the template's contexts depend on them as on the templates (ArgTyper::callClasses()).

	/**
	 * @return list<string>
	 */
	public function argumentCallClasses(string $projectRelativePath): array
	{
		$classes = [];
		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while ($queue !== []) {
			$rel = array_pop($queue);
			foreach ($this->index->incomingEdges($rel) as $edge) {
				if ($edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY) {
					continue;
				}

				$includerRel = $edge['includer'];
				foreach (array_merge($this->resolveContexts($includerRel), [TemplateContext::root([])]) as $context) {
					foreach ($this->argTyper->callClasses($edge['site'], $context) as $class) {
						$classes[$class] = true;
					}
				}

				if (!isset($visited[$includerRel])) {
					$visited[$includerRel] = true;
					$queue[] = $includerRel;
				}
			}
		}

		$classes = array_map('strval', array_keys($classes));
		sort($classes, SORT_STRING);

		return $classes;
	}

	/**
	 * @return list<array{includer: string, latteLine: int, target: string}>
	 */
	public function cutCycleEdges(): array
	{
		return array_values($this->cutEdges);
	}

	// A depth-cap cut (a straight, non-cyclic chain deeper than DEPTH_CAP) is a DIFFERENT failure
	// mode from a true on-stack cycle cut: which edge gets cut depends on DFS visitation order,
	// which is caller/entry-point dependent for a long enough chain - reporting it as
	// orisai.nette.latte.includeCycle would make that diagnostic worker/traversal-order-dependent. Kept in its
	// own bucket so cutCycleEdges() stays exclusively true-cycle cuts.

	/**
	 * @return list<array{includer: string, latteLine: int, target: string}>
	 */
	public function depthCapCuts(): array
	{
		return array_values($this->depthCapCuts);
	}

	/**
	 * @return list<TemplateContext>
	 */
	private function resolveContexts(string $rel): array
	{
		return $this->resolveContextsTracked($rel)['contexts'];
	}

	// A node is "tainted" when its own resolution - or any child it recursed into - had an edge
	// truncated by the stack-cut guard below. A cut's outcome depends on which files are already
	// on the DFS stack, which depends on the caller's entry point, so a tainted node's result is
	// call-order-dependent and must never be memoized: caching it would let a later, differently
	// -ordered call read back a truncated result computed for a different traversal. Untainted
	// nodes are a pure function of the (fixed) graph and are safe to memoize permanently.

	/**
	 * @return array{contexts: list<TemplateContext>, tainted: bool}
	 */
	private function resolveContextsTracked(string $rel): array
	{
		if (isset($this->memo[$rel])) {
			return ['contexts' => $this->memo[$rel], 'tainted' => false];
		}

		$this->stack[$rel] = true;
		$targetAbsolute = $this->absoluteFor($rel);

		$contexts = [];
		$tainted = false;
		// The includers of a template nothing live renders are not rendered either: nothing reaches it.
		$edges = $this->orphans !== null && $this->orphans->isCertain($rel) ? [] : $this->index->incomingEdges($rel);
		foreach ($edges as $edge) {
			$includerRel = $edge['includer'];
			$site = $edge['site'];

			// A discovery marker names a renderer CLASS, not a template, and carries no variable
			// payload by construction - it can neither be recursed into nor contribute a context, so
			// it is dropped before the cycle/depth bookkeeping rather than after (a marker reaching
			// the depth cap would otherwise taint this node's memoization for nothing).
			if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
				continue;
			}

			if (isset($this->stack[$includerRel])) {
				$this->recordCutEdge($includerRel, $site->getLatteLine(), $rel);
				$tainted = true;

				continue;
			}

			if (count($this->stack) >= self::DEPTH_CAP) {
				$this->recordDepthCapCut($includerRel, $site->getLatteLine(), $rel);
				$tainted = true;

				continue;
			}

			$includerAbsolute = $this->absoluteFor($includerRel);
			if ($includerAbsolute === null) {
				continue;
			}

			$includerResult = $this->resolveContextsTracked($includerRel);
			if ($includerResult['tainted']) {
				$tainted = true;
			}

			foreach ($includerResult['contexts'] as $includerContext) {
				$contexts[] = $this->buildEdgeContext(
					$includerRel,
					$includerAbsolute,
					$site,
					$includerContext,
					$targetAbsolute,
				);
			}
		}

		unset($this->stack[$rel]);

		if ($contexts === []) {
			$contexts = [
				TemplateContext::root(
					$this->declaredVarsResolver->forFile($targetAbsolute),
					$this->declaredVarsResolver->provenanceForFile($targetAbsolute),
				),
			];
		}

		$resolved = $this->dedupeAndSort(
			$this->overlayRendererVars($rel, $targetAbsolute, $this->overlayFactoryVars($rel, $contexts)),
		);

		if (!$tainted) {
			$this->memo[$rel] = $resolved;
		}

		return ['contexts' => $resolved, 'tainted' => $tainted];
	}

	// The WEAKEST layer of every context this file has: TemplateFactory injects its variables into
	// the template object before rendering, so they are ambient, and anything the file declares or
	// an include site passes explicitly wins over them by construction (existing keys are never
	// overwritten below). Applied to edge contexts too, not only the root one: a template the store
	// links to a renderer is rendered directly whatever else includes it, and under Latte 2 an
	// include hands the target the includer's whole param set anyway, so the variables reach it
	// through the includer's own contexts as well.

	/**
	 * @param list<TemplateContext> $contexts
	 * @return list<TemplateContext>
	 */
	private function overlayFactoryVars(string $rel, array $contexts): array
	{
		if ($this->factoryProvidedVars === null) {
			return $contexts;
		}

		$factoryVars = $this->factoryProvidedVars->typesFor($rel);
		if ($factoryVars === []) {
			return $contexts;
		}

		$factoryProvenance = $this->factoryProvidedVars->provenanceFor($rel);
		$factoryMaybe = $this->factoryProvidedVars->maybeFor($rel);

		$overlaid = [];
		foreach ($contexts as $context) {
			$vars = $context->getVars();
			$provenance = $context->getProvenance();
			$maybe = $context->getMaybe();
			foreach ($factoryVars as $name => $type) {
				if (array_key_exists($name, $vars)) {
					continue;
				}

				$vars[$name] = $type;
				$provenance[$name] = $factoryProvenance[$name] ?? 'factory:?';
				if (isset($factoryMaybe[$name])) {
					$maybe[$name] = $factoryMaybe[$name];
				}
			}

			$overlaid[] = new TemplateContext(
				$vars,
				$context->getChain(),
				$provenance,
				$maybe,
				$context->getLate(),
				$context->getOpen(),
			);
		}

		return $overlaid;
	}

	// What the renderers of this template assign in PHP, weaker still than the factory's variables (an include
	// argument, a declaration and the includer's own variables win): defined, possibly undefined with the reason, or
	// undefined because assigned only after the render. A template declaring {templateType} or {parameters} states
	// its whole variable set, so nothing is added there.

	/**
	 * @param list<TemplateContext> $contexts
	 * @return list<TemplateContext>
	 */
	private function overlayRendererVars(string $rel, ?string $absolute, array $contexts): array
	{
		if ($this->rendererVariables === null || $absolute === null) {
			return $contexts;
		}

		$declarations = $this->index->declarationsFor($absolute);
		if ($declarations->getTemplateTypeClass() !== null || $declarations->getParameters() !== null) {
			return $contexts;
		}

		$assigned = $this->rendererVariables->resolveFor($rel);
		if ($assigned['vars'] === [] && $assigned['late'] === [] && $assigned['open'] === null) {
			return $contexts;
		}

		$mentioned = $this->mentioned->forTemplate($rel);
		if ($mentioned !== null) {
			$assigned['vars'] = array_intersect_key($assigned['vars'], $mentioned);
			$assigned['late'] = array_intersect_key($assigned['late'], $mentioned);
		}

		$overlaid = [];
		foreach ($contexts as $context) {
			$vars = $context->getVars();
			$provenance = $context->getProvenance();
			$maybe = $context->getMaybe();
			foreach ($assigned['vars'] as $name => $type) {
				if (array_key_exists($name, $vars)) {
					continue;
				}

				$vars[$name] = $type;
				$provenance[$name] = self::RENDERER_PROVENANCE;
				if (isset($assigned['maybe'][$name])) {
					$maybe[$name] = $assigned['maybe'][$name];
				}
			}

			$late = $context->getLate();
			foreach ($assigned['late'] as $name => $reason) {
				if (!array_key_exists($name, $vars)) {
					$late[$name] ??= $reason;
				}
			}

			$overlaid[] = new TemplateContext(
				$vars,
				$context->getChain(),
				$provenance,
				$maybe,
				$late,
				$context->getOpen() ?? $assigned['open'],
			);
		}

		return $overlaid;
	}

	// Keyed by the cut edge's own identity so a tainted node re-resolving on a later call (never
	// memoized - see resolveContextsTracked()) re-discovers the same cuts without duplicating
	// them; cutCycleEdges() must stay stable across repeated calls to the same entry point.
	private function recordCutEdge(string $includerRel, int $latteLine, string $target): void
	{
		$key = $includerRel . '#' . $latteLine . '#' . $target;
		$this->cutEdges[$key] = ['includer' => $includerRel, 'latteLine' => $latteLine, 'target' => $target];
	}

	private function recordDepthCapCut(string $includerRel, int $latteLine, string $target): void
	{
		$key = $includerRel . '#' . $latteLine . '#' . $target;
		$this->depthCapCuts[$key] = ['includer' => $includerRel, 'latteLine' => $latteLine, 'target' => $target];
	}

	private function buildEdgeContext(
		string $includerRel,
		string $includerAbsolute,
		IncludeTarget $site,
		TemplateContext $context,
		?string $targetAbsolute
	): TemplateContext
	{
		$scope = EdgeScope::resolve(
			$site,
			$context,
			$this->argTyper,
			fn (): array => $this->topLevelVars($includerAbsolute),
			$this->includeIsolation,
		);
		$open = $scope['open'];

		$provenance = $this->edgeProvenance($includerRel, $includerAbsolute, $site, $context, $scope['namedKeys']);

		// EDGE-LOCAL, and the one factory variable pair that is: $control/$presenter name the
		// RENDERER'S OWN IDENTITY, so an includer's value describes the includer, never the target.
		// Latte 2 really does hand the target the includer's whole param set, so keeping it would not
		// be wrong - it would be one context per includer for every shared partial, since each
		// carries a different class. Measured on this corpus: app/templates/@layout.latte went from 4
		// contexts to 41, multiplying every one of its findings (and its baseline counts) by ten. The
		// target's OWN records answer for it instead, right after this in overlayFactoryVars(), and a
		// target with no records of its own is left without the variable: a partial reading
		// $presenter then reports variable.undefined (a false positive, the price of not
		// multiplying contexts). Only the still-inherited factory value is dropped: an include site passing
		// $control explicitly has overwritten the provenance and keeps its value. Dropped BEFORE the
		// captured overlay below: a capture re-observes or narrows a name the edge provides, it must
		// never carry the includer's identity back in (an {include}d partial that is also an
		// auto-layout extender would otherwise hand every layout one more context per renderer).
		foreach (FactoryProvidedVars::RENDERER_IDENTITY_VARIABLES as $name) {
			if (strpos($provenance[$name] ?? '', self::FACTORY_PROVENANCE_PREFIX) === 0) {
				unset($scope['vars'][$name], $provenance[$name]);
			}
		}

		// What the includer's renderers assign is the target's too, but the target joins it with every other way it
		// is rendered (RendererVariables walks up to every renderer reaching it): carried per includer it would make a
		// variable look certain on one includer's way and tell the includers apart, one context each.
		foreach ($scope['vars'] as $name => $_) {
			if (
				($provenance[$name] ?? '') === self::RENDERER_PROVENANCE
				&& !array_key_exists($name, $scope['namedKeys'])
			) {
				unset($scope['vars'][$name], $provenance[$name]);
			}
		}

		// Narrowing overlay, delegated to the shared helper so ContextResolver and
		// IncludeContractChecker can never independently drift (see EdgeScope's own drift-warning
		// comment for the hazard this avoids). The declared-target overlay below always runs after
		// and always wins per variable, so a captured type can never override a target's own
		// declaration, by construction alone.
		$overlaid = $this->capturedOverlay->overlay(
			$scope['vars'],
			$scope['namedKeys'],
			$includerRel,
			$includerAbsolute,
			$site->getLatteLine(),
			$site->getRawTarget(),
			$context->canonicalHash(),
		);
		$vars = $overlaid['vars'];
		$namedKeys = $overlaid['namedKeys'];

		foreach (array_keys($overlaid['overlaidNames']) as $name) {
			$provenance[$name] = 'captured:' . $includerRel . '#' . $site->getLatteLine();
		}

		$declaredTarget = $this->declaredVarsResolver->forFile($targetAbsolute);
		$declaredProvenance = $this->declaredVarsResolver->provenanceForFile($targetAbsolute);

		if ($open) {
			foreach ($declaredTarget as $name => $type) {
				if (array_key_exists($name, $namedKeys)) {
					$vars[$name] = $type;
					$provenance[$name] = $declaredProvenance[$name] ?? 'declared:varType';
				} else {
					$vars[$name] = 'mixed';
					$provenance[$name] = 'default:mixed';
				}
			}
		} else {
			$vars = array_merge($vars, $declaredTarget);
			foreach (array_keys($declaredTarget) as $name) {
				$provenance[$name] = $declaredProvenance[$name] ?? 'declared:varType';
			}
		}

		// A variable the includer has only possibly, other than one its renderers assign (the target joins those
		// itself), reaches the target the same way unless the site passes it or the target declares it.
		$maybe = [];
		foreach ($context->getMaybe() as $name => $reason) {
			if (
				array_key_exists($name, $vars)
				&& !array_key_exists($name, $namedKeys)
				&& !array_key_exists($name, $declaredTarget)
				&& !isset($overlaid['overlaidNames'][$name])
			) {
				$maybe[$name] = $reason;
			}
		}

		// A name the arguments provide on some of their values only is the target's possibly; one the target declares
		// is the include's to report (IncludeContractChecker).
		foreach ($scope['maybe'] as $name => [$type, $reason]) {
			if (array_key_exists($name, $declaredTarget) || array_key_exists($name, $vars)) {
				continue;
			}

			$vars[$name] = $type;
			$provenance[$name] = 'arg:' . $includerRel . '#' . $site->getLatteLine();
			$maybe[$name] = self::siteReason($includerRel, $site, $reason);
		}

		return new TemplateContext(
			$vars,
			array_merge($context->getChain(), [$includerRel]),
			$provenance,
			$maybe,
			[],
			$scope['opener'] !== null
				? self::siteReason($includerRel, $site, $scope['opener'])
					. ', so the variables of this template are not known completely'
				: null,
		);
	}

	public static function siteReason(string $includerRel, IncludeTarget $site, string $reason): string
	{
		return sprintf("the {%s} in '%s' on line %d %s", $site->getTag(), $includerRel, $site->getLatteLine(), $reason);
	}

	// Per-var provenance (consumed by dumpLatteVarOrigin) for the edge-provided scope ONLY - the
	// captured-overlay and declared-target overlays each layer their own label on top in
	// buildEdgeContext(), same order those overlays themselves apply in. namedKeys already identifies
	// exactly the "explicit arg" names for every tag (see EdgeScope::resolve - sandbox's vars IS its
	// namedKeys, include/embed/layout's namedKeys is the args subset, import's is empty), so the only
	// tag needing extra handling here is layout/extends' own top-level-var contribution.

	/**
	 * @param array<string, string> $namedKeys
	 * @return array<string, string>
	 */
	private function edgeProvenance(
		string $includerRel,
		string $includerAbsolute,
		IncludeTarget $site,
		TemplateContext $context,
		array $namedKeys
	): array
	{
		$provenance = $context->getProvenance();

		if (EdgeScope::isLayoutTag($site->getTag())) {
			foreach (array_keys($this->topLevelVars($includerAbsolute)) as $name) {
				$provenance[$name] = 'topLevel:' . $includerRel;
			}
		}

		foreach (array_keys($namedKeys) as $name) {
			$provenance[$name] = 'arg:' . $includerRel . '#' . $site->getLatteLine();
		}

		return $provenance;
	}

	/**
	 * @return array<string, string>
	 */
	private function topLevelVars(string $absoluteFile): array
	{
		return $this->index->factsFor($absoluteFile)->getTopLevelVars();
	}

	private function absoluteFor(string $projectRelativePath): ?string
	{
		if ($this->relativeToAbsolute === null) {
			$map = [];
			foreach ($this->universe->files() as $absolute) {
				$map[$this->universe->relativePath($absolute)] = $absolute;
			}

			$this->relativeToAbsolute = $map;
		}

		return $this->relativeToAbsolute[$projectRelativePath] ?? null;
	}

	/**
	 * @param list<TemplateContext> $contexts
	 * @return list<TemplateContext>
	 */
	private function dedupeAndSort(array $contexts): array
	{
		$byHash = [];
		foreach ($contexts as $context) {
			$hash = $context->canonicalHash();
			if (!isset($byHash[$hash])) {
				$byHash[$hash] = $context;
			}
		}

		ksort($byHash, SORT_STRING);

		return array_values($byHash);
	}

}
