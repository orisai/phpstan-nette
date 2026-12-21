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

	/**
	 * The classes whose declared method returns typed an unpacked or key argument of an edge reaching this template,
	 * at any include hop above it.
	 *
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

	/**
	 * The edges cut on a non-cyclic chain deeper than `DEPTH_CAP`, kept apart from the cycle cuts as which edge is cut
	 * depends on the traversal order.
	 *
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

	/**
	 * @return array{contexts: list<TemplateContext>, tainted: bool} `tainted`: an edge of the node or of a node it
	 *   recursed into was cut, so the result depends on the entry point and is not memoised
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

			// Before the cycle/depth checks: a discovery marker reaching the depth cap would taint the memo for nothing.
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
				continue; // @codeCoverageIgnore a file edge comes from a readable template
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

	/**
	 * Adds the TemplateFactory's variables to every context, root and edge ones, never overwriting a variable the
	 * context has.
	 *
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

	/**
	 * Adds what the template's renderers assign in PHP, after the factory's variables, unless the template declares
	 * `{templateType}`, which states its whole variable set.
	 *
	 * @param list<TemplateContext> $contexts
	 * @return list<TemplateContext>
	 */
	private function overlayRendererVars(string $rel, ?string $absolute, array $contexts): array
	{
		if ($this->rendererVariables === null || $absolute === null) {
			return $contexts;
		}

		$declarations = $this->index->declarationsFor($absolute);
		if ($declarations->getTemplateTypeClass() !== null) {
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

	private function recordCutEdge(string $includerRel, int $latteLine, string $target): void
	{
		// Keyed by the edge, as a tainted node re-resolving on a later call finds the same cuts again.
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
		$context = EdgeScope::includerContext($site, $context, $this->index->declarationsFor($includerAbsolute));
		$scope = EdgeScope::resolve(
			$site,
			$context,
			$this->argTyper,
			fn (): array => $this->topLevelVars($includerAbsolute),
			$this->includeIsolation,
		);
		$open = $scope['open'];

		$provenance = $this->edgeProvenance($includerRel, $includerAbsolute, $site, $context, $scope['namedKeys']);

		// The inherited factory $control/$presenter describe the includer, not the target; dropped before the capture.
		foreach (FactoryProvidedVars::RENDERER_IDENTITY_VARIABLES as $name) {
			if (strpos($provenance[$name] ?? '', self::FACTORY_PROVENANCE_PREFIX) === 0) {
				unset($scope['vars'][$name], $provenance[$name]);
			}
		}

		// The target joins its renderers' variables itself, over every way it is rendered.
		foreach ($scope['vars'] as $name => $_) {
			if (
				($provenance[$name] ?? '') === self::RENDERER_PROVENANCE
				&& !array_key_exists($name, $scope['namedKeys'])
			) {
				unset($scope['vars'][$name], $provenance[$name]);
			}
		}

		// The declared-target overlay must run after this one, so a capture never overrides a declaration.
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

		// A variable the includer has only possibly reaches the target so, unless the site passes it or the target declares it.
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

		// Names the arguments provide possibly; a declared one is IncludeContractChecker's to report.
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

	/**
	 * Per-variable provenance of the edge-provided scope, before the captured and declared-target overlays.
	 *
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

		return $this->relativeToAbsolute[$projectRelativePath] ?? $this->universe->outsideFile($projectRelativePath);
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
