<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Declarations\CommonClassAncestor;
use OriPhpstan\Nette\Latte\Declarations\HandedTypeDescriptions;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_unique;
use function array_values;
use function count;
use function preg_replace;
use function sort;
use function sprintf;
use function strcmp;
use function strlen;
use function strpos;
use function substr;
use function usort;
use const SORT_STRING;

final class ContextResolver
{

	private const DEPTH_CAP = 16;

	private const DECLARED_PROVENANCE_PREFIX = 'declared:';

	/** A declared variable the way to the template passes a value of its own. */
	private const PASSED_PROVENANCE_SUFFIX = ' (passed)';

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

	private ?TypeDescriptionUnion $typeUnion;

	private ?HandedTypeDescriptions $handedTypes;

	/** @var array<string, array{main: TemplateContext, outgoing: TemplateContext, blocks: array<string, TemplateContext>}> */
	private array $memo = [];

	/** @var array<string, true> */
	private array $stack = [];

	/** @var array<string, string>|null */
	private ?array $relativeToAbsolute = null;

	/** @var array<string, true> the templates a site computing its target reaches, itself or through another */
	private array $possiblyReached = [];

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
		?OrphanTemplates $orphans = null,
		?TypeDescriptionUnion $typeUnion = null,
		?HandedTypeDescriptions $handedTypes = null
	)
	{
		$this->handedTypes = $handedTypes;
		$this->orphans = $orphans;
		$this->typeUnion = $typeUnion;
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
	 * The variables of the template's main body: per variable the union of what every way reaching the template gives
	 * it, an `{include block from file}` counted only where nothing else reaches the file.
	 */
	public function contextFor(string $projectRelativePath): TemplateContext
	{
		return $this->resolve($projectRelativePath)['main'];
	}

	/**
	 * The variables of each block an `{include block from file}` renders: the file's ways joined with the edges naming
	 * the block.
	 *
	 * @return array<string, TemplateContext> block name => context
	 */
	public function blockContextsFor(string $projectRelativePath): array
	{
		return $this->resolve($projectRelativePath)['blocks'];
	}

	/**
	 * The variables the template may hand on to the templates it includes, from every way reaching it.
	 */
	public function outgoingContextFor(string $projectRelativePath): TemplateContext
	{
		return $this->resolve($projectRelativePath)['outgoing'];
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
				foreach ([$this->resolve($includerRel)['outgoing'], TemplateContext::root([])] as $context) {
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
	 * @return array{main: TemplateContext, outgoing: TemplateContext, blocks: array<string, TemplateContext>}
	 */
	private function resolve(string $rel): array
	{
		return $this->resolveTracked($rel)['resolved'];
	}

	/**
	 * @return array{resolved: array{main: TemplateContext, outgoing: TemplateContext, blocks: array<string, TemplateContext>}, tainted: bool} `tainted`: an edge of the node or of a node it
	 *   recursed into was cut, so the result depends on the entry point and is not memoised
	 */
	private function resolveTracked(string $rel): array
	{
		if (isset($this->memo[$rel])) {
			return ['resolved' => $this->memo[$rel], 'tainted' => false];
		}

		$this->stack[$rel] = true;
		$targetAbsolute = $this->absoluteFor($rel);

		/** @var list<array{TemplateContext, string, array{string, int, string}|null}> $whole */
		$whole = [];
		/** @var array<string, non-empty-list<array{TemplateContext, string, array{string, int, string}|null}>> $blocks */
		$blocks = [];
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

			$includerResult = $this->resolveTracked($includerRel);
			if ($includerResult['tainted']) {
				$tainted = true;
			}

			if ($site->isPossible() || isset($this->possiblyReached[$includerRel])) {
				$this->possiblyReached[$rel] = true;
			}

			$entry = [
				$this->buildEdgeContext(
					$includerRel,
					$includerAbsolute,
					$site,
					$includerResult['resolved']['outgoing'],
					$targetAbsolute,
				),
				self::siteLabel($includerRel, $site),
				[$includerRel, $site->getLatteLine(), $site->getBlock() !== null ? $rel . '#' . $site->getBlock() : $rel],
			];
			if ($site->getBlock() !== null) {
				$blocks[$site->getBlock()][] = $entry;
			} else {
				$whole[] = $entry;
			}
		}

		unset($this->stack[$rel]);

		$all = $whole;
		foreach ($blocks as $entries) {
			$all = array_merge($all, $entries);
		}

		if ($all === []) {
			$all = [[
				TemplateContext::root(
					$this->declaredVarsResolver->forFile($targetAbsolute),
					$this->declaredVarsResolver->provenanceForFile($targetAbsolute),
				),
				'',
				null,
			]];
		}

		$all = $this->overlay($rel, $targetAbsolute, $all);
		$main = $whole !== [] ? $this->overlay($rel, $targetAbsolute, $whole) : $all;
		$resolvedBlocks = [];
		foreach ($blocks as $blockName => $entries) {
			$entries = $this->overlay($rel, $targetAbsolute, $entries);
			$resolvedBlocks[$blockName] = $this->union($whole !== [] ? array_merge($main, $entries) : $entries);
		}

		$resolved = [
			'main' => $this->union($main),
			'outgoing' => $this->union($all),
			'blocks' => $resolvedBlocks,
		];

		if (!$tainted) {
			$this->memo[$rel] = $resolved;
		}

		return ['resolved' => $resolved, 'tainted' => $tainted];
	}

	/**
	 * @param non-empty-list<array{TemplateContext, string, array{string, int, string}|null}> $entries
	 * @return non-empty-list<array{TemplateContext, string, array{string, int, string}|null}>
	 */
	private function overlay(string $rel, ?string $targetAbsolute, array $entries): array
	{
		$contexts = [];
		foreach ($entries as [$context]) {
			$contexts[] = $context;
		}

		$contexts = $this->overlayRendererVars($rel, $targetAbsolute, $this->overlayFactoryVars($rel, $contexts));
		$overlaid = [];
		foreach ($entries as $i => [, $label, $site]) {
			$overlaid[] = [$contexts[$i], $label, $site];
		}

		return $overlaid;
	}

	/**
	 * One context of several: per variable the union of their types, certain where every context has it certainly,
	 * possibly undefined otherwise with a reason naming a way that passes it and one that does not.
	 *
	 * @param non-empty-list<array{TemplateContext, string, array{string, int, string}|null}> $entries context, the way
	 *   reaching the template, its include site
	 */
	private function union(array $entries): TemplateContext
	{
		if (count($entries) === 1) {
			return $entries[0][0];
		}

		usort($entries, static fn (array $a, array $b): int => strcmp($a[1], $b[1]));

		$types = [];
		$passing = [];
		$provenance = [];
		$maybe = [];
		$omitted = [];
		$allLate = [];
		$open = null;
		$chain = [];
		$renderers = [];
		$rendererTypes = [];
		foreach ($entries as [$context, $label]) {
			foreach ($context->getRenderers() as $name => $classes) {
				$renderers[$name] = self::joinedRenderers($renderers, $name, $classes);
			}

			foreach ($context->getVars() as $name => $type) {
				if (($context->getRenderers()[$name] ?? null) === null) {
					$types[$name][$type] = true;
				} else {
					$rendererTypes[$name] = isset($rendererTypes[$name])
						? self::commonClass($rendererTypes[$name], $type)
						: $type;
				}

				$passing[$name] ??= $label;
			}

			$provenance += $context->getProvenance();
			$maybe += $context->getMaybe();
			foreach ($context->getOmitted() as $name => $sites) {
				$omitted[$name] = array_merge($omitted[$name] ?? [], $sites);
			}

			$allLate += $context->getLate();
			$open ??= $context->getOpen();
			foreach ($context->getChain() as $includer) {
				$chain[$includer] = true;
			}
		}

		foreach ($rendererTypes as $name => $type) {
			$types[$name][$type] = true;
		}

		$vars = [];
		$joined = [];
		foreach ($types as $name => $descriptions) {
			$vars[$name] = $this->typeUnion !== null
				? $this->typeUnion->ofKeys($descriptions)
				: DeclarationInjector::flatUnion(array_map('strval', array_keys($descriptions)));
			if (count($descriptions) > 1) {
				$joined[$name] = true;
			}

			foreach ($entries as [$context, $label, $site]) {
				if (array_key_exists($name, $context->getVars())) {
					continue;
				}

				$late = $context->getLate()[$name] ?? null;
				$entryOpen = $context->getOpen();
				if ($late === null && $entryOpen === null && $site !== null) {
					$omitted[$name][] = $site;
				}

				$maybe[$name] ??= $late ?? $entryOpen ?? ($label === $passing[$name]
					? 'one ' . substr($label, strlen('the ')) . ' does not pass it, while another does'
					: sprintf('%s does not pass it, while %s does', $label, $passing[$name]));
			}
		}

		$late = [];
		foreach ($allLate as $name => $reason) {
			if (!array_key_exists($name, $vars)) {
				$late[$name] = $reason;
			}
		}

		$chain = array_map('strval', array_keys($chain));
		sort($chain, SORT_STRING);

		return new TemplateContext(
			$vars,
			$chain,
			array_intersect_key($provenance, $vars),
			$maybe,
			$late,
			$open,
			$joined,
			array_intersect_key($omitted, $maybe),
			$renderers,
		);
	}

	/**
	 * @param array<string, list<string>|null> $renderers
	 * @param list<string>|null $classes
	 * @return list<string>|null
	 */
	private static function joinedRenderers(array $renderers, string $name, ?array $classes): ?array
	{
		if (!array_key_exists($name, $renderers)) {
			return $classes;
		}

		$known = $renderers[$name];
		if ($known === null || $classes === null) {
			return null;
		}

		$joined = array_values(array_unique(array_merge($known, $classes)));
		sort($joined, SORT_STRING);

		return $joined;
	}

	/**
	 * The deepest common class of two renderers' types, as a template of several renderers has it, null where either
	 * may be.
	 */
	private static function commonClass(string $a, string $b): string
	{
		$bareA = (string) preg_replace('~\|null$~D', '', $a);
		$bareB = (string) preg_replace('~\|null$~D', '', $b);
		$common = CommonClassAncestor::of($bareA, $bareB);

		return ($bareA !== $a || $bareB !== $b) && $common !== CommonClassAncestor::NO_COMMON_ANCESTOR
			? $common . '|null'
			: $common;
	}

	private static function siteLabel(string $includerRel, IncludeTarget $site): string
	{
		return sprintf("the {%s} in '%s'", $site->getTag(), $includerRel);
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

		$ownRenderers = [];
		foreach (FactoryProvidedVars::RENDERER_IDENTITY_VARIABLES as $name) {
			$classes = $this->factoryProvidedVars->rendererClassesFor($rel, $name);
			if ($classes !== []) {
				$ownRenderers[$name] = $classes;
			}
		}

		$overlaid = [];
		foreach ($contexts as $context) {
			$vars = $context->getVars();
			$provenance = $context->getProvenance();
			$maybe = $context->getMaybe();
			$renderers = $context->getRenderers();
			foreach ($ownRenderers as $name => $classes) {
				$renderers[$name] = self::joinedRenderers($renderers, $name, $classes);
			}

			foreach ($factoryVars as $name => $type) {
				if (array_key_exists($name, $vars)) {
					// The includer's renderer and the template's own are both ways to it.
					if (
						($context->getRenderers()[$name] ?? null) !== null
						&& strpos($provenance[$name] ?? '', self::DECLARED_PROVENANCE_PREFIX) !== 0
					) {
						$vars[$name] = self::commonClass($vars[$name], $type);
						if (isset($factoryMaybe[$name])) {
							$maybe[$name] ??= $factoryMaybe[$name];
						}
					}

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
				$context->getJoined(),
				$context->getOmitted(),
				$renderers,
			);
		}

		return $overlaid;
	}

	/**
	 * Adds what the template's renderers assign in PHP, after the factory's variables, unless the template declares
	 * `{templateType}`, which states its whole variable set. A declared variable keeps its declared class and has what
	 * the assigned value knows more.
	 *
	 * @param list<TemplateContext> $contexts
	 * @return list<TemplateContext>
	 */
	private function overlayRendererVars(string $rel, ?string $absolute, array $contexts): array
	{
		if ($this->rendererVariables === null || $absolute === null) {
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

		$whole = $this->index->declarationsFor($absolute)->getTemplateTypeClass() !== null;
		$overlaid = [];
		foreach ($contexts as $context) {
			$vars = $context->getVars();
			$provenance = $context->getProvenance();
			$maybe = $context->getMaybe();
			$open = $context->getOpen() ?? $assigned['open'];
			foreach ($assigned['vars'] as $name => $type) {
				if ($open !== null && $this->handedTypes !== null) {
					$type = $this->handedTypes->replaceable($type);
				}

				if (array_key_exists($name, $vars)) {
					if ($this->handedTypes !== null && self::isDeclaredOnly($provenance[$name] ?? '')) {
						$vars[$name] = $this->handedTypes->declared(
							$vars[$name],
							isset($assigned['maybe'][$name]) ? $this->handedTypes->replaceable($type) : $type,
						);
					}

					continue;
				}

				if ($whole) {
					continue;
				}

				$vars[$name] = $type;
				$provenance[$name] = self::RENDERER_PROVENANCE;
				if (isset($assigned['maybe'][$name])) {
					$maybe[$name] = $assigned['maybe'][$name];
				}
			}

			if ($whole) {
				$overlaid[] = $context->withVars($vars);

				continue;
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
				$open,
				$context->getJoined(),
				$context->getOmitted(),
				$context->getRenderers(),
			);
		}

		return $overlaid;
	}

	private static function isDeclaredOnly(string $provenance): bool
	{
		return strpos($provenance, self::DECLARED_PROVENANCE_PREFIX) === 0
			&& strpos($provenance, self::PASSED_PROVENANCE_SUFFIX) === false;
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
			foreach ($declaredTarget as $name => $type) {
				$passed = $vars[$name] ?? null;
				$vars[$name] = $type;
				$provenance[$name] = $declaredProvenance[$name] ?? 'declared:varType';
				if ($passed !== null && $this->handedTypes !== null) {
					$vars[$name] = $this->handedTypes->declared($type, $passed);
					$provenance[$name] .= self::PASSED_PROVENANCE_SUFFIX;
				}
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

		$omitted = array_intersect_key($context->getOmitted(), $maybe);
		$joined = [];
		foreach ($context->getJoined() as $name => $_) {
			if (
				array_key_exists($name, $vars)
				&& !array_key_exists($name, $namedKeys)
				&& !array_key_exists($name, $declaredTarget)
				&& !isset($overlaid['overlaidNames'][$name])
			) {
				$joined[$name] = true;
			}
		}

		return new TemplateContext(
			$vars,
			array_merge($context->getChain(), [$includerRel]),
			$provenance,
			$maybe,
			[],
			$this->openReason($includerRel, $site, $context, $scope['opener']),
			$joined,
			$omitted,
			$this->edgeRenderers($site, $context, $includerAbsolute, $scope['namedKeys'], $vars),
		);
	}

	/**
	 * Why the target may have variables the edge does not give it; a site only possibly naming its target opens those of
	 * every template below too.
	 */
	private function openReason(
		string $includerRel,
		IncludeTarget $site,
		TemplateContext $context,
		?string $opener
	): ?string
	{
		if ($opener === null && $site->isPossible()) {
			$opener = 'computes its target, which may be another template';
		}

		if ($opener !== null) {
			return self::siteReason($includerRel, $site, $opener)
				. ', so the variables of this template are not known completely';
		}

		return isset($this->possiblyReached[$includerRel]) ? $context->getOpen() : null;
	}

	/**
	 * The classes of the variables naming the renderer the edge hands on: kept where the target gets the includer's
	 * value, whatever type a declaration or a capture gives it.
	 *
	 * @param array<string, string> $namedKeys
	 * @param array<string, string> $vars
	 * @return array<string, list<string>|null>
	 */
	private function edgeRenderers(
		IncludeTarget $site,
		TemplateContext $context,
		string $includerAbsolute,
		array $namedKeys,
		array $vars
	): array
	{
		$renderers = [];
		$inherits = EdgeScope::inheritsScope($site, $this->includeIsolation);
		$assigned = EdgeScope::isLayoutTag($site->getTag()) ? $this->topLevelVars($includerAbsolute) : [];
		foreach (FactoryProvidedVars::RENDERER_IDENTITY_VARIABLES as $name) {
			if (!array_key_exists($name, $vars)) {
				continue;
			}

			$source = $name;
			if (array_key_exists($name, $namedKeys)) {
				$source = $this->argTyper->variableNamed($site, $name);
			} elseif (!$inherits || array_key_exists($name, $assigned)) {
				$source = null;
			}

			$renderers[$name] = $source === null ? null : ($context->getRenderers()[$source] ?? null);
		}

		return $renderers;
	}

	public static function siteReason(string $includerRel, IncludeTarget $site, string $reason): string
	{
		return self::siteLabel($includerRel, $site) . ' ' . $reason;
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

}
