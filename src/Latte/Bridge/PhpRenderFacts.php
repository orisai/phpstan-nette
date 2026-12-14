<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use function array_flip;
use function array_map;
use function array_unique;
use function array_values;
use function ksort;
use function serialize;
use function sha1;
use function sort;
use function strcmp;
use function usort;
use const SORT_STRING;

/**
 * @phpstan-type MutationArrayShape array{kind: MutationFact::KIND_*, phase: MutationFact::PHASE_*, effectiveness: MutationFact::EFFECTIVE_*, line: int, argument: string|null}
 * @phpstan-type FactsArrayShape array{assignments: array<string, array{typeString: string, certainty: Certainty::*, sites: list<array{file: string, line: int}>}>, setFileTargets: list<array{kind: SetFileFact::KIND_*, path: string|null, certainty: Certainty::*, site: array{file: string, line: int}, phase: MutationFact::PHASE_*, effectiveness: MutationFact::EFFECTIVE_*}>, templateClass: array{className: string, channel: TemplateClassFact::CHANNEL_*, certainty: Certainty::*, sites: list<int>}|null, renderSites: list<array{fileArgPresent: bool, literalPath: string|null, site: array{file: string, line: int}}>, readSet: list<string>, templateClassCandidates: list<array{className: string, channel: TemplateClassFact::CHANNEL_*, certainty: Certainty::*, sites: list<int>}>, views: array<string, array{name: string, certainty: Certainty::*, sites: list<array{file: string, line: int}>, sources: list<MutationArrayShape|string>}>, mutations: list<MutationArrayShape>, hasOpenViewSet: bool, discovery: DiscoveryShape|null, createTemplateControl: self::CONTROL_*|null, filters: array<string, CallableShape>, openFilterSites: list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>, functions: array<string, CallableShape>, openFunctionSites: list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>, renderContexts: list<ContextShape>, renderTargetOpeners: list<string>, endContexts: list<ContextShape>, lifecycleTraced: bool, unsentSetups: list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}>}
 * @phpstan-import-type CallableShape from CallableFact
 * @phpstan-import-type DiscoveryShape from DiscoveryFact
 * @phpstan-import-type ContextShape from RenderContextFact
 */
final class PhpRenderFacts
{

	// The FIRST ARGUMENT every path to Nette\Bridges\ApplicationLatte\TemplateFactory::createTemplate()
	// ends up passing, joined over the whole class. It decides two of the factory's own injected
	// variables and nothing else: $control IS that argument, and $presenter is
	// $control->getPresenterIfExists(). SELF is the renderer's own instance (Control::createTemplate()
	// and Presenter::createTemplate() both pass $this, and a call site may pass it explicitly), NONE
	// is a standalone $factory->createTemplate() that passes no control at all, OTHER is an argument
	// this walk cannot resolve to either - including two call sites of the same class disagreeing.
	// Absent (null) means no createTemplate() path was observed at all, which is a different answer
	// again and must stay distinguishable from OTHER for no reason other than honesty: both deny the
	// variables, but only OTHER says something was seen.

	public const CONTROL_SELF = 'self';

	public const CONTROL_NONE = 'none';

	public const CONTROL_OTHER = 'other';

	/** @var array<string, AssignmentFact> */
	private array $assignments;

	/** @var list<SetFileFact> */
	private array $setFileTargets;

	private ?TemplateClassFact $templateClass;

	/** @var list<RenderSiteFact> */
	private array $renderSites;

	/** @var list<string> */
	private array $readSet;

	/** @var list<TemplateClassFact> */
	private array $templateClassCandidates;

	/** @var array<string, ViewFact> */
	private array $views;

	/** @var list<MutationFact> */
	private array $mutations;

	private bool $hasOpenViewSet;

	private ?DiscoveryFact $discovery;

	/** @var self::CONTROL_*|null */
	private ?string $createTemplateControl;

	/** @var array<string, CallableFact> */
	private array $filters;

	/** @var list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}> */
	private array $openFilterSites;

	/** @var array<string, CallableFact> */
	private array $functions;

	/** @var list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}> */
	private array $openFunctionSites;

	/** @var list<RenderContextFact> */
	private array $renderContexts;

	/** @var list<string> */
	private array $renderTargetOpeners;

	/** @var list<RenderContextFact> */
	private array $endContexts;

	private bool $lifecycleTraced;

	/** @var list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}> */
	private array $unsentSetups;

	/**
	 * @param array<string, AssignmentFact> $assignments
	 * @param list<SetFileFact> $setFileTargets
	 * @param list<RenderSiteFact> $renderSites
	 * @param list<string> $readSet
	 * @param list<TemplateClassFact> $templateClassCandidates
	 * @param array<string, ViewFact> $views
	 * @param list<MutationFact> $mutations
	 * @param self::CONTROL_*|null $createTemplateControl
	 * @param array<string, CallableFact> $filters
	 * @param list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}> $openFilterSites
	 * @param array<string, CallableFact> $functions
	 * @param list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}> $openFunctionSites
	 * @param list<RenderContextFact> $renderContexts
	 * @param list<string> $renderTargetOpeners
	 * @param list<RenderContextFact> $endContexts
	 * @param list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}> $unsentSetups
	 */
	public function __construct(
		array $assignments,
		array $setFileTargets,
		?TemplateClassFact $templateClass,
		array $renderSites,
		array $readSet,
		array $templateClassCandidates = [],
		array $views = [],
		array $mutations = [],
		bool $hasOpenViewSet = false,
		?DiscoveryFact $discovery = null,
		?string $createTemplateControl = null,
		array $filters = [],
		array $openFilterSites = [],
		array $functions = [],
		array $openFunctionSites = [],
		array $renderContexts = [],
		array $renderTargetOpeners = [],
		array $endContexts = [],
		bool $lifecycleTraced = false,
		array $unsentSetups = []
	)
	{
		ksort($assignments, SORT_STRING);
		$this->assignments = $assignments;
		$this->setFileTargets = self::sortBySite(
			$setFileTargets,
			static fn (SetFileFact $fact): array => $fact->getSite(),
		);
		$this->templateClass = $templateClass;
		$this->renderSites = self::sortBySite(
			$renderSites,
			static fn (RenderSiteFact $fact): array => $fact->getSite(),
		);

		$readSet = array_values(array_unique($readSet));
		sort($readSet, SORT_STRING);
		$this->readSet = $readSet;

		// Walk encounter order is already deterministic and IS the canonical order - never sorted.
		$this->templateClassCandidates = $templateClassCandidates;

		ksort($views, SORT_STRING);
		$this->views = $views;
		$this->mutations = self::sortMutationsByLifecycle($mutations);
		$this->hasOpenViewSet = $hasOpenViewSet;
		$this->discovery = $discovery;
		$this->createTemplateControl = $createTemplateControl;
		ksort($filters, SORT_STRING);
		$this->filters = $filters;
		$this->openFilterSites = $openFilterSites;
		ksort($functions, SORT_STRING);
		$this->functions = $functions;
		$this->openFunctionSites = $openFunctionSites;
		$this->renderContexts = $renderContexts;
		$renderTargetOpeners = array_values(array_unique($renderTargetOpeners));
		sort($renderTargetOpeners, SORT_STRING);
		$this->renderTargetOpeners = $renderTargetOpeners;
		$this->endContexts = $endContexts;
		$this->lifecycleTraced = $lifecycleTraced;
		$this->unsentSetups = $unsentSetups;
	}

	public static function empty(): self
	{
		return new self([], [], null, [], []);
	}

	/**
	 * @param FactsArrayShape $data
	 */
	public static function fromArray(array $data): self
	{
		// Read before any branch: a scope merge rebuilds $data, past the size PHPStan keeps the shape precise for.
		[
			'assignments' => $assignmentsData,
			'setFileTargets' => $setFileTargetsData,
			'renderSites' => $renderSitesData,
			'templateClass' => $templateClassData,
			'templateClassCandidates' => $templateClassCandidatesData,
			'views' => $viewsData,
			'mutations' => $mutationsData,
			'filters' => $filtersData,
			'functions' => $functionsData,
			'readSet' => $readSetData,
			'hasOpenViewSet' => $hasOpenViewSetData,
			'discovery' => $discoveryData,
			'createTemplateControl' => $createTemplateControlData,
			'openFilterSites' => $openFilterSitesData,
			'openFunctionSites' => $openFunctionSitesData,
			'renderContexts' => $renderContextsData,
			'renderTargetOpeners' => $renderTargetOpenersData,
			'endContexts' => $endContextsData,
			'lifecycleTraced' => $lifecycleTracedData,
			'unsentSetups' => $unsentSetupsData,
		] = $data;

		$assignments = [];
		foreach ($assignmentsData as $var => $fact) {
			$assignments[$var] = AssignmentFact::fromArray($fact);
		}

		$setFileTargets = array_map(
			static fn (array $fact): SetFileFact => SetFileFact::fromArray($fact),
			$setFileTargetsData,
		);

		$renderSites = array_map(
			static fn (array $fact): RenderSiteFact => RenderSiteFact::fromArray($fact),
			$renderSitesData,
		);

		$templateClass = $templateClassData === null ? null : TemplateClassFact::fromArray($templateClassData);

		$templateClassCandidates = array_map(
			static fn (array $fact): TemplateClassFact => TemplateClassFact::fromArray($fact),
			$templateClassCandidatesData,
		);

		$views = [];
		foreach ($viewsData as $name => $fact) {
			$views[$name] = ViewFact::fromArray($fact);
		}

		$mutations = array_map(
			static fn (array $fact): MutationFact => MutationFact::fromArray($fact),
			$mutationsData,
		);

		$filters = [];
		foreach ($filtersData as $fact) {
			$filters[$fact['name']] = CallableFact::fromArray($fact);
		}

		$functions = [];
		foreach ($functionsData as $fact) {
			$functions[$fact['name']] = CallableFact::fromArray($fact);
		}

		return new self(
			$assignments,
			$setFileTargets,
			$templateClass,
			$renderSites,
			$readSetData,
			$templateClassCandidates,
			$views,
			$mutations,
			$hasOpenViewSetData,
			$discoveryData === null ? null : DiscoveryFact::fromArray($discoveryData),
			$createTemplateControlData,
			$filters,
			$openFilterSitesData,
			$functions,
			$openFunctionSitesData,
			array_map(
				static fn (array $context): RenderContextFact => RenderContextFact::fromArray($context),
				$renderContextsData,
			),
			$renderTargetOpenersData,
			array_map(
				static fn (array $context): RenderContextFact => RenderContextFact::fromArray($context),
				$endContextsData,
			),
			$lifecycleTracedData,
			$unsentSetupsData,
		);
	}

	/**
	 * @return array<string, AssignmentFact>
	 */
	public function getAssignments(): array
	{
		return $this->assignments;
	}

	/**
	 * @return list<SetFileFact>
	 */
	public function getSetFileTargets(): array
	{
		return $this->setFileTargets;
	}

	public function getTemplateClass(): ?TemplateClassFact
	{
		return $this->templateClass;
	}

	/**
	 * @return list<TemplateClassFact>
	 */
	public function getTemplateClassCandidates(): array
	{
		return $this->templateClassCandidates;
	}

	/**
	 * @return list<RenderSiteFact>
	 */
	public function getRenderSites(): array
	{
		return $this->renderSites;
	}

	/**
	 * @return list<string>
	 */
	public function getReadSet(): array
	{
		return $this->readSet;
	}

	/**
	 * @return array<string, ViewFact>
	 */
	public function getViews(): array
	{
		return $this->views;
	}

	/**
	 * @return list<MutationFact>
	 */
	public function getMutations(): array
	{
		return $this->mutations;
	}

	public function hasOpenViewSet(): bool
	{
		return $this->hasOpenViewSet;
	}

	public function getDiscovery(): ?DiscoveryFact
	{
		return $this->discovery;
	}

	/**
	 * @return self::CONTROL_*|null
	 */
	public function getCreateTemplateControl(): ?string
	{
		return $this->createTemplateControl;
	}

	/**
	 * @return array<string, CallableFact>
	 */
	public function getFilters(): array
	{
		return $this->filters;
	}

	public function hasOpenFilterSet(): bool
	{
		return $this->openFilterSites !== [];
	}

	/**
	 * @return list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>
	 */
	public function getOpenFilterSites(): array
	{
		return $this->openFilterSites;
	}

	/**
	 * @return array<string, CallableFact>
	 */
	public function getFunctions(): array
	{
		return $this->functions;
	}

	/**
	 * @return list<array{file: string, line: int, method: string, reason: CallableFact::OPEN_*}>
	 */
	public function getOpenFunctionSites(): array
	{
		return $this->openFunctionSites;
	}

	// The renders of the class's templates, path by path; none when no path renders one the walk can see.

	/**
	 * @return list<RenderContextFact>
	 */
	public function getRenderContexts(): array
	{
		return $this->renderContexts;
	}

	// The methods no lifecycle path calls that change the view or the own template's file: a caller outside may
	// make any path render what they set.

	/**
	 * @return list<string>
	 */
	public function getRenderTargetOpeners(): array
	{
		return $this->renderTargetOpeners;
	}

	// The template objects the class hands on at the end of its paths to be rendered outside the trace, way by way.

	/**
	 * @return list<RenderContextFact>
	 */
	public function getEndContexts(): array
	{
		return $this->endContexts;
	}

	// A presenter whose own template only the traced sends render: a template no context reaches is rendered elsewhere.
	public function isLifecycleTraced(): bool
	{
		return $this->lifecycleTraced;
	}

	// The template variables and files a presenter sets up only on paths that send no template: every path running the
	// write redirects or sends another response, certain where none of those responses may render the template.

	/**
	 * @return list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}>
	 */
	public function getUnsentSetups(): array
	{
		return $this->unsentSetups;
	}

	public function getCanonicalHash(): string
	{
		return sha1(serialize($this->toArray()));
	}

	/**
	 * @return FactsArrayShape
	 */
	public function toArray(): array
	{
		$assignments = [];
		foreach ($this->assignments as $var => $fact) {
			$assignments[$var] = $fact->toArray();
		}

		$views = [];
		foreach ($this->views as $name => $fact) {
			$views[$name] = $fact->toArray();
		}

		return [
			'assignments' => $assignments,
			'setFileTargets' => array_map(
				static fn (SetFileFact $fact): array => $fact->toArray(),
				$this->setFileTargets,
			),
			'templateClass' => $this->templateClass === null ? null : $this->templateClass->toArray(),
			'renderSites' => array_map(static fn (RenderSiteFact $fact): array => $fact->toArray(), $this->renderSites),
			'readSet' => $this->readSet,
			'templateClassCandidates' => array_map(
				static fn (TemplateClassFact $fact): array => $fact->toArray(),
				$this->templateClassCandidates,
			),
			'views' => $views,
			'mutations' => array_map(static fn (MutationFact $fact): array => $fact->toArray(), $this->mutations),
			'hasOpenViewSet' => $this->hasOpenViewSet,
			'discovery' => $this->discovery === null ? null : $this->discovery->toArray(),
			'createTemplateControl' => $this->createTemplateControl,
			'filters' => array_map(static fn (CallableFact $fact): array => $fact->toArray(), $this->filters),
			'openFilterSites' => $this->openFilterSites,
			'functions' => array_map(static fn (CallableFact $fact): array => $fact->toArray(), $this->functions),
			'openFunctionSites' => $this->openFunctionSites,
			'renderContexts' => array_map(
				static fn (RenderContextFact $context): array => $context->toArray(),
				$this->renderContexts,
			),
			'renderTargetOpeners' => $this->renderTargetOpeners,
			'endContexts' => array_map(
				static fn (RenderContextFact $context): array => $context->toArray(),
				$this->endContexts,
			),
			'lifecycleTraced' => $this->lifecycleTraced,
			'unsentSetups' => $this->unsentSetups,
		];
	}

	/**
	 * @template T of SetFileFact|RenderSiteFact
	 * @param list<T> $facts
	 * @param callable(T): array{file: string, line: int} $siteOf
	 * @return list<T>
	 */
	private static function sortBySite(array $facts, callable $siteOf): array
	{
		usort($facts, static function ($a, $b) use ($siteOf): int {
			$byFile = strcmp($siteOf($a)['file'], $siteOf($b)['file']);

			return $byFile !== 0 ? $byFile : $siteOf($a)['line'] <=> $siteOf($b)['line'];
		});

		return $facts;
	}

	/**
	 * @param list<MutationFact> $mutations
	 * @return list<MutationFact>
	 */
	private static function sortMutationsByLifecycle(array $mutations): array
	{
		// Every field participates in the comparison, so fully equal facts are the only ties -
		// interchangeable in the serialization, keeping the order canonical on PHP 7.4's
		// non-stable usort too.
		$phaseOrder = array_flip(MutationFact::LIFECYCLE_PHASE_ORDER);
		usort($mutations, static function (MutationFact $a, MutationFact $b) use ($phaseOrder): int {
			$byPhase = $phaseOrder[$a->getPhase()] <=> $phaseOrder[$b->getPhase()];
			if ($byPhase !== 0) {
				return $byPhase;
			}

			$byLine = $a->getLine() <=> $b->getLine();
			if ($byLine !== 0) {
				return $byLine;
			}

			$byKind = strcmp($a->getKind(), $b->getKind());
			if ($byKind !== 0) {
				return $byKind;
			}

			$byArgument = strcmp($a->getArgument() ?? '', $b->getArgument() ?? '');

			return $byArgument !== 0 ? $byArgument : strcmp($a->getEffectiveness(), $b->getEffectiveness());
		});

		return $mutations;
	}

}
