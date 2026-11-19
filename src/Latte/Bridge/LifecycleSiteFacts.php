<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use Closure;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Tracing\LatteTraceHooks;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use function array_flip;
use function array_key_first;
use function array_keys;
use function count;
use function in_array;
use function sort;
use function strlen;
use function strncmp;
use function strpos;
use function strrpos;
use function substr;
use function uasort;
use const SORT_STRING;

// The view, mutation and setFile facts of a renderer, read off where its traced paths ran each setView(),
// changeAction(), switch(), setFile() and render with a file (LatteTraceHooks::getSites()): in which lifecycle step,
// on which way into the class, and whether every path of that way that renders ran it.
/**
 * @phpstan-type Site array{kind: MutationFact::KIND_*|LatteTraceHooks::SITE_RENDER|LatteTraceHooks::SITE_ASSIGN|LatteTraceHooks::SITE_OWN_FILE, file: string, line: int, argument: string|null, target: array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null}
 * @phpstan-type EndState array{entry: string, sent: string|null, responded: string|null, respondedAt: string|null, rendered: bool, renders: list<array{own: bool, view: string|null, entry: string|null, file: string|null, fileSite: string|null, conventional: bool}>, fileSite: string|null, failed: bool, external: bool, creation: bool, everyAction: bool, sites: array<string, bool>}
 * @phpstan-type ViewEntry array{certainty: Certainty::HAPPENS|Certainty::MAYBE, sites: list<array{file: string, line: int}>, sources: list<MutationFact|string>}
 * @phpstan-import-type SetFileEntry from DiscoveryResolver
 */
final class LifecycleSiteFacts
{

	private const PHASES = [
		Lifecycle::PHASE_CONSTRUCT => MutationFact::PHASE_CONSTRUCT,
		Lifecycle::PHASE_INJECT => MutationFact::PHASE_CONSTRUCT,
		Lifecycle::PHASE_CHECK_REQUIREMENTS => MutationFact::PHASE_STARTUP,
		Lifecycle::PHASE_STARTUP => MutationFact::PHASE_STARTUP,
		Lifecycle::PHASE_ACTION => MutationFact::PHASE_ACTION,
		Lifecycle::PHASE_SIGNAL => MutationFact::PHASE_SIGNAL,
		Lifecycle::PHASE_BEFORE_RENDER => MutationFact::PHASE_BEFORE_RENDER,
		Lifecycle::PHASE_RENDER => MutationFact::PHASE_RENDER,
		Lifecycle::PHASE_AFTER_RENDER => MutationFact::PHASE_AFTER_RENDER,
		Lifecycle::PHASE_SHUTDOWN => MutationFact::PHASE_SHUTDOWN,
		Lifecycle::PHASE_EXTERNAL => MutationFact::PHASE_OUTSIDE,
	];

	// Presenter::run() sets the view after the constructor and the inject methods and reads it last in
	// sendTemplate(), after afterRender(), before shutdown() (LifecycleStepsParityTest, ViewMutationParityTest).
	// The responses that render nothing of the presenter's own template; sendResponse() and sendTemplate() with a
	// template may render it.
	private const NON_TEMPLATE_RESPONSES = ['sendjson', 'sendpayload'];

	private const VIEW_EFFECTIVENESS = [
		MutationFact::PHASE_CREATE_TEMPLATE => MutationFact::EFFECTIVE_MAYBE,
		MutationFact::PHASE_CONSTRUCT => MutationFact::EFFECTIVE_NO,
		MutationFact::PHASE_STARTUP => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_ACTION => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_SIGNAL => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_BEFORE_RENDER => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_RENDER => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_AFTER_RENDER => MutationFact::EFFECTIVE_YES,
		MutationFact::PHASE_SHUTDOWN => MutationFact::EFFECTIVE_NO,
		MutationFact::PHASE_OUTSIDE => MutationFact::EFFECTIVE_MAYBE,
	];

	/** @var list<string|null> */
	private array $layouts = [];

	/** @var list<SetFileFact> */
	private array $setFiles = [];

	/** @var list<MutationFact> */
	private array $mutations = [];

	/** @var array<string, ViewEntry> */
	private array $views = [];

	private bool $open = false;

	/** @var list<SetFileEntry> */
	private array $entries = [];

	/** @var array<string, bool> */
	private array $formulaViews = [];

	/** @var list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}> */
	private array $unsentSetups = [];

	private function __construct()
	{
	}

	/**
	 * @param array<string, Site> $sites
	 * @param list<EndState> $states
	 * @param Closure(string): bool $isFirstParty
	 * @param Closure(string): (string|null) $conventionPath
	 */
	public static function of(
		bool $presenter,
		array $sites,
		array $states,
		Closure $isFirstParty,
		Closure $conventionPath
	): self
	{
		$facts = new self();
		$order = array_flip(MutationFact::LIFECYCLE_PHASE_ORDER);

		/** @var array<string, array<int, array{always: bool, live: bool, phases: array<MutationFact::PHASE_*, true>}>> $runs */
		$runs = [];
		foreach ($states as $index => $state) {
			foreach ($state['sites'] as $key => $always) {
				$live = substr($key, -strlen(LatteTraceHooks::UNREACHABLE)) !== LatteTraceHooks::UNREACHABLE;
				$key = $live ? $key : substr($key, 0, -strlen(LatteTraceHooks::UNREACHABLE));
				$cut = (int) strrpos($key, "\0");
				$id = substr($key, 0, $cut);
				$phase = $state['creation']
					? MutationFact::PHASE_CREATE_TEMPLATE
					: self::PHASES[substr($key, $cut + 1)] ?? MutationFact::PHASE_OUTSIDE;
				$run = $runs[$id][$index] ?? ['always' => false, 'live' => false, 'phases' => []];
				$run['always'] = $run['always'] || ($always && $live);
				$run['live'] = $run['live'] || $live;
				$run['phases'][$phase] = true;
				$runs[$id][$index] = $run;
			}
		}

		uasort(
			$sites,
			static fn (array $a, array $b): int => [$a['file'], $a['line'], $a['kind']] <=> [$b['file'], $b['line'], $b['kind']],
		);

		/** @var array<string, MutationFact> $mutationOf */
		$mutationOf = [];
		foreach ($sites as $id => $site) {
			if (!isset($runs[$id]) || !$isFirstParty($site['file'])) {
				continue;
			}

			$phases = [];
			foreach ($runs[$id] as $run) {
				$phases += $run['phases'];
			}

			$phase = self::earliest($phases, $order);
			if ($site['kind'] === LatteTraceHooks::SITE_ASSIGN || $site['kind'] === LatteTraceHooks::SITE_OWN_FILE) {
				if ($presenter) {
					$facts->unsentSetup($site, $states, $runs[$id]);
				}

				continue;
			}

			if ($site['kind'] === MutationFact::KIND_SET_LAYOUT) {
				if ($presenter && !in_array($site['argument'], $facts->layouts, true)) {
					$facts->layouts[] = $site['argument'];
				}

				continue;
			}

			if ($site['kind'] === MutationFact::KIND_SET_FILE || $site['kind'] === LatteTraceHooks::SITE_RENDER) {
				$facts->fileSite(
					$presenter,
					$id,
					isset($sites[$id . "\0own"]),
					$site,
					$states,
					$runs[$id],
					$order,
					$conventionPath,
					$phase,
				);

				continue;
			}

			if (!$presenter) {
				continue;
			}

			$effects = [];
			foreach ($phases as $each => $_) {
				$effects[self::VIEW_EFFECTIVENESS[$each]] = true;
			}

			$effectiveness = count($effects) === 1 ? array_key_first($effects) : MutationFact::EFFECTIVE_MAYBE;
			$mutation = new MutationFact($site['kind'], $phase, $effectiveness, $site['line'], $site['argument']);
			$facts->mutations[] = $mutation;
			if ($effectiveness === MutationFact::EFFECTIVE_NO) {
				continue;
			}

			$mutationOf[$id] = $mutation;
			if ($effectiveness === MutationFact::EFFECTIVE_MAYBE) {
				if ($site['argument'] === null) {
					$facts->open = true;
				} else {
					$facts->addView($site['argument'], Certainty::MAYBE, $site, $mutation);
				}
			}
		}

		if ($presenter) {
			$facts->sentViews($sites, $states, $runs, $mutationOf);
			$facts->formulaViews($states);
		}

		return $facts;
	}

	/**
	 * @return list<SetFileFact>
	 */
	public function getSetFiles(): array
	{
		return $this->setFiles;
	}

	// The layouts a setLayout() some traced path runs names, null for a dynamic one. The layout is looked for when the
	// template renders, after every step, so any call counts.

	/**
	 * @return list<string|null>
	 */
	public function getLayouts(): array
	{
		return $this->layouts;
	}

	/**
	 * @return list<MutationFact>
	 */
	public function getMutations(): array
	{
		return $this->mutations;
	}

	/**
	 * @return array<string, ViewEntry>
	 */
	public function getViews(): array
	{
		return $this->views;
	}

	public function hasOpenViewSet(): bool
	{
		return $this->open;
	}

	/**
	 * @return list<array{kind: 'assign'|'setFile', name: string|null, file: string, line: int, certainty: Certainty::HAPPENS|Certainty::MAYBE, actions: list<string>}>
	 */
	public function getUnsentSetups(): array
	{
		return $this->unsentSetups;
	}

	// The views a path renders the own template of: true where some path renders it with no file set, the formula's
	// file, false where every one renders a file a setFile() set.

	/**
	 * @return array<string, bool>
	 */
	public function getFormulaViews(): array
	{
		return $this->formulaViews;
	}

	/**
	 * @param list<EndState> $states
	 */
	private function formulaViews(array $states): void
	{
		foreach ($states as $state) {
			if ($state['failed'] || $state['external']) {
				continue;
			}

			foreach ($state['renders'] as $render) {
				if (!$render['own'] || $render['view'] === null) {
					continue;
				}

				$this->formulaViews[$render['view']] = ($this->formulaViews[$render['view']] ?? false)
					|| $render['conventional'];
			}
		}
	}

	/**
	 * @return list<SetFileEntry>
	 */
	public function getEntries(): array
	{
		return $this->entries;
	}

	// The views the paths send that a mutation they ran names: certain where every path of a way into the class that
	// sends a view sends that one. A path sending a view no literal names opens the view set.

	/**
	 * @param array<string, Site> $sites
	 * @param list<EndState> $states
	 * @param array<string, array<int, array{always: bool, live: bool, phases: array<MutationFact::PHASE_*, true>}>> $runs
	 * @param array<string, MutationFact> $mutationOf
	 */
	private function sentViews(array $sites, array $states, array $runs, array $mutationOf): void
	{
		/** @var array<string, array<string, true>> $sentByEntry */
		$sentByEntry = [];
		foreach ($states as $state) {
			if (!$state['failed'] && !$state['external'] && $state['sent'] !== null) {
				$sentByEntry[$state['entry']][$state['sent']] = true;
			}
		}

		foreach ($states as $index => $state) {
			$view = $state['sent'];
			if ($state['failed'] || $state['external'] || $view === null) {
				continue;
			}

			if ($view === Lifecycle::UNKNOWN_ACTION) {
				continue;
			}

			if ($view === '') {
				$this->open = true;

				continue;
			}

			foreach ($mutationOf as $id => $mutation) {
				if (!isset($runs[$id][$index]) || $sites[$id]['argument'] !== $view) {
					continue;
				}

				$effective = false;
				foreach ($runs[$id][$index]['phases'] as $phase => $_) {
					$effective = $effective || self::VIEW_EFFECTIVENESS[$phase] === MutationFact::EFFECTIVE_YES;
				}

				if (!$effective) {
					continue;
				}

				$this->addView(
					$view,
					count($sentByEntry[$state['entry']]) === 1 ? Certainty::HAPPENS : Certainty::MAYBE,
					$sites[$id],
					$mutation,
				);
			}
		}
	}

	/**
	 * @param Certainty::HAPPENS|Certainty::MAYBE $certainty
	 * @param Site $site
	 */
	private function addView(string $view, string $certainty, array $site, MutationFact $mutation): void
	{
		$existing = $this->views[$view] ?? null;
		if ($existing === null) {
			$this->views[$view] = [
				'certainty' => $certainty,
				'sites' => [['file' => $site['file'], 'line' => $site['line']]],
				'sources' => [$mutation],
			];

			return;
		}

		if ($certainty === Certainty::HAPPENS) {
			$existing['certainty'] = Certainty::HAPPENS;
		}

		$known = false;
		foreach ($existing['sources'] as $source) {
			$known = $known || $source === $mutation;
		}

		if (!$known) {
			$existing['sites'][] = ['file' => $site['file'], 'line' => $site['line']];
			$existing['sources'][] = $mutation;
		}

		$this->views[$view] = $existing;
	}

	// A setFile() or a render with a file argument: a candidate of the view each path running it sends (of the way into
	// the class it is, for a control), certain where every such path that renders ran it; of every view when every path
	// that renders did. It is the chosen file where a path running it renders it: a setFile() on the own template unless
	// every path running it renders another file it sets later, a render or a file of another template object wherever
	// it runs. One run from outside is a candidate of no view that is never chosen.

	/**
	 * @param Site $site
	 * @param list<EndState> $states
	 * @param array<int, array{always: bool, live: bool, phases: array<MutationFact::PHASE_*, true>}> $runs
	 * @param array<MutationFact::PHASE_*, int> $order
	 * @param Closure(string): (string|null) $conventionPath
	 * @param MutationFact::PHASE_* $phase
	 */
	private function fileSite(
		bool $presenter,
		string $id,
		bool $own,
		array $site,
		array $states,
		array $runs,
		array $order,
		Closure $conventionPath,
		string $phase
	): void
	{
		$target = $site['target'];
		if ($target === null) {
			return;
		}

		$createdFileRendered = self::rendersCreatedFile($states);
		/** @var array<string, array{scope: 'view'|'class'|'open', view: string|null, method: string|null, certain: bool, phases: array<MutationFact::PHASE_*, true>, ran: bool, chosen: bool}> $groups */
		$groups = [];
		$all = ['certain' => true, 'phases' => [], 'states' => 0];
		$live = [];
		foreach ($states as $index => $state) {
			$run = $runs[$index] ?? null;
			if (
				(($state['failed'] || $state['responded'] === NetteModel::RESPONDED_REDIRECT) && $run === null)
				|| (
					$presenter
					&& !$state['external']
					&& $state['sent'] === null
					&& $state['responded'] === null
					&& $run === null
				)
			) {
				continue;
			}

			if ($presenter && ($state['creation'] || $state['everyAction'])) {
				$key = 'hook:' . $state['entry'];
				$groups[$key] ??= [
					'scope' => 'class',
					'view' => null,
					'method' => null,
					'certain' => true,
					'phases' => [],
					'ran' => false,
					'chosen' => false,
				];
			} elseif ($presenter && !$state['external']) {
				$all['states']++;
				$all['certain'] = $all['certain'] && $run !== null && $run['always'];
				$all['phases'] += $run['phases'] ?? [];
				// A response not running the site renders some other template, if any.
				if ($state['sent'] === null && $run === null) {
					continue;
				}

				$bucket = $state['sent'] ?? $state['entry'];
				$bucket = $bucket === Lifecycle::UNKNOWN_ACTION ? '' : $bucket;
				$key = 'view:' . $bucket;
				$groups[$key] ??= [
					'scope' => $bucket === '' ? 'open' : 'view',
					'view' => $bucket === '' ? null : $bucket,
					'method' => null,
					'certain' => true,
					'phases' => [],
					'ran' => false,
					'chosen' => false,
				];
			} else {
				$key = 'entry:' . $state['entry'];
				$groups[$key] ??= [
					'scope' => 'open',
					'view' => null,
					'method' => $presenter ? null : $state['entry'],
					'certain' => true,
					'phases' => [],
					'ran' => false,
					'chosen' => false,
				];
			}

			$groups[$key]['certain'] = $groups[$key]['certain'] && $run !== null && $run['always'];
			$groups[$key]['phases'] += $run['phases'] ?? [];
			$groups[$key]['ran'] = $groups[$key]['ran'] || $run !== null;
			$groups[$key]['chosen'] = $groups[$key]['chosen'] || (
				$run !== null
				&& !($presenter && $state['external'] && !$state['everyAction'] && !$state['creation'])
				&& ($state['creation']
					? $state['fileSite'] === $id && $createdFileRendered
					: !$own || self::rendersSite($id, $state))
			);
			if ($run !== null && $run['live']) {
				$live[$key] = true;
			}
		}

		$everyViewChosen = true;
		foreach ($groups as $key => $group) {
			if (strncmp($key, 'view:', 5) === 0) {
				$everyViewChosen = $everyViewChosen && $group['chosen'];
			}
		}

		if ($presenter && $all['states'] > 0 && $all['certain'] && $everyViewChosen) {
			foreach ($groups as $key => $_) {
				if (strncmp($key, 'view:', 5) === 0) {
					unset($groups[$key]);
				}
			}

			$groups = ['class' => [
				'scope' => 'class',
				'view' => null,
				'method' => null,
				'certain' => true,
				'phases' => $all['phases'],
				'ran' => true,
				'chosen' => true,
			]] + $groups;
		}

		$happens = false;
		foreach ($groups as $key => $group) {
			if (!$group['ran']) {
				continue;
			}

			$happens = $happens || $group['certain'];
			$this->entries[] = [
				'kind' => $target['kind'],
				'path' => $target['path'],
				'certainty' => $group['certain'] ? Certainty::HAPPENS : Certainty::MAYBE,
				'line' => $site['line'],
				'phase' => self::earliest($group['phases'], $order),
				'effectiveness' => MutationFact::EFFECTIVE_YES,
				'scope' => $group['scope'],
				'scopeView' => $group['view'],
				'conventionMethod' => $target['conventionMethod'],
				'conventionPath' => $target['kind'] === SetFileFact::KIND_CONVENTION && $target['conventionMethod'] !== null
					? $conventionPath($target['conventionMethod'])
					: null,
				'method' => $group['method'],
				'unreachable' => $key !== 'class' && !isset($live[$key]),
				'chosen' => $group['chosen'],
			];
		}

		if ($site['kind'] !== MutationFact::KIND_SET_FILE) {
			return;
		}

		$this->setFiles[] = new SetFileFact(
			$target['kind'],
			$target['path'],
			$happens ? Certainty::HAPPENS : Certainty::MAYBE,
			['file' => $site['file'], 'line' => $site['line']],
			$phase,
			MutationFact::EFFECTIVE_YES,
		);
		$this->mutations[] = new MutationFact(
			MutationFact::KIND_SET_FILE,
			$phase,
			MutationFact::EFFECTIVE_YES,
			$site['line'],
			$target['path'],
		);
	}

	// A template variable or file written only on paths that send no template: every path running it redirects or
	// responds without rendering the template, none of them from outside or a hook run on its own. Certain where no
	// response may be the template.

	/**
	 * @param Site $site
	 * @param list<EndState> $states
	 * @param array<int, array{always: bool, live: bool, phases: array<MutationFact::PHASE_*, true>}> $runs
	 */
	private function unsentSetup(array $site, array $states, array $runs): void
	{
		$actions = [];
		$certain = true;
		foreach ($runs as $index => $run) {
			$state = $states[$index];
			if (!$run['live'] || $state['failed']) {
				continue;
			}

			if (
				$state['external']
				|| $state['creation']
				|| $state['everyAction']
				|| $state['sent'] !== null
				|| $state['rendered']
				|| $state['responded'] === null
			) {
				return;
			}

			$at = (string) $state['respondedAt'];
			$method = substr($at, 0, (int) strpos($at, ':'));
			$certain = $certain && (
				$state['responded'] === NetteModel::RESPONDED_REDIRECT
				|| in_array($method, self::NON_TEMPLATE_RESPONSES, true)
			);
			$actions[$state['entry']] = true;
		}

		if ($actions === []) {
			return;
		}

		$actions = array_keys($actions);
		sort($actions, SORT_STRING);
		$this->unsentSetups[] = [
			'kind' => $site['kind'] === LatteTraceHooks::SITE_ASSIGN ? 'assign' : 'setFile',
			'name' => $site['kind'] === LatteTraceHooks::SITE_ASSIGN ? $site['argument'] : null,
			'file' => $site['file'],
			'line' => $site['line'],
			'certainty' => $certain ? Certainty::HAPPENS : Certainty::MAYBE,
			'actions' => $actions,
		];
	}

	// A file createTemplate() sets is rendered where a path renders the template with the file it was created with, or
	// where no path renders the template at all.

	/**
	 * @param list<EndState> $states
	 */
	private static function rendersCreatedFile(array $states): bool
	{
		$rendered = false;
		foreach ($states as $state) {
			if ($state['creation'] || $state['failed']) {
				continue;
			}

			foreach ($state['renders'] as $render) {
				if (!$render['own']) {
					continue;
				}

				if ($render['fileSite'] === null && !$render['conventional']) {
					return true;
				}

				$rendered = true;
			}
		}

		return !$rendered;
	}

	// A path running a setFile() on the own template renders the file it set unless it renders only files set later.

	/**
	 * @param EndState $state
	 */
	private static function rendersSite(string $id, array $state): bool
	{
		$other = false;
		foreach ($state['renders'] as $render) {
			if (!$render['own']) {
				continue;
			}

			if ($render['fileSite'] === $id) {
				return true;
			}

			$other = true;
		}

		return !$other;
	}

	/**
	 * @param array<MutationFact::PHASE_*, true> $phases
	 * @param array<MutationFact::PHASE_*, int> $order
	 * @return MutationFact::PHASE_*
	 */
	private static function earliest(array $phases, array $order): string
	{
		$earliest = MutationFact::PHASE_OUTSIDE;
		foreach ($phases as $phase => $_) {
			if ($order[$phase] < $order[$earliest]) {
				$earliest = $phase;
			}
		}

		return $earliest;
	}

}
