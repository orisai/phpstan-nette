<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\MentionedVariables;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use function array_keys;
use function array_map;
use function array_pop;
use function array_values;
use function explode;
use function file_get_contents;
use function implode;
use function ksort;
use function serialize;
use function sha1;
use function sort;
use function stripos;
use const SORT_STRING;

/**
 * The connected components of the template graph: the smallest sets of templates no edge leaves, which bound what the
 * analysis of a template reads.
 */
final class TemplateNeighbourhood
{

	private TemplateEdgeIndex $edgeIndex;

	private LatteUniverse $universe;

	private ?DiscoveryStore $discoveryStore;

	private MentionedVariables $mentioned;

	/** @var array<string, string>|null template => component id */
	private ?array $componentOf = null;

	/** @var array<string, list<string>> component id => members */
	private array $members = [];

	/** @var array<string, string> component id => digest */
	private array $digests = [];

	/** @var array<string, array{ancestors: array<string, bool>, records: list<array{class: string, kind: string, view: string|null, template: string, possible: bool}>}> */
	private array $upward = [];

	public function __construct(
		TemplateEdgeIndex $edgeIndex,
		LatteUniverse $universe,
		?DiscoveryStore $discoveryStore = null,
		bool $discoveryStoreEnabled = false
	)
	{
		$this->mentioned = new MentionedVariables($edgeIndex, $universe);
		$this->edgeIndex = $edgeIndex;
		$this->universe = $universe;
		$this->discoveryStore = $discoveryStoreEnabled ? $discoveryStore : null;
	}

	/**
	 * @return list<string>
	 */
	public function members(string $relativePath): array
	{
		$component = $this->componentOf()[$relativePath] ?? null;

		return $component === null ? [$relativePath] : $this->members[$component];
	}

	/**
	 * The renderer classes of every template of the component.
	 *
	 * @return list<string>
	 */
	public function rendererClasses(string $relativePath): array
	{
		if ($this->discoveryStore === null) {
			return [];
		}

		$classes = [];
		foreach ($this->members($relativePath) as $member) {
			foreach ($this->discoveryStore->recordsForTemplate($member) as $record) {
				$classes[$record['class']] = true;
			}

			foreach ($this->discoveryStore->bindingsForTemplate($member) as $record) {
				$classes[$record['class']] = true;
			}
		}

		$classes = array_keys($classes);
		sort($classes, SORT_STRING);

		return $classes;
	}

	/**
	 * The variables the template and those it includes can read.
	 *
	 * @return array<string, true>|null null for any
	 */
	public function mentionedVariables(string $relativePath): ?array
	{
		return $this->mentioned->forTemplate($relativePath);
	}

	/**
	 * Whether the text of the template holds the name, in any case.
	 */
	public function mentions(string $relativePath, string $name): bool
	{
		$source = @file_get_contents($this->universe->absolutePath($relativePath));

		return $source === false || stripos($source, $name) !== false;
	}

	/**
	 * Every template whose include sites can feed a context of this one: its includers, transitively.
	 *
	 * @return list<string>
	 */
	public function ancestors(string $relativePath): array
	{
		return array_map('strval', array_keys($this->upward($relativePath)['ancestors']));
	}

	/**
	 * The includers only a tag whose target is computed may reach the template from.
	 *
	 * @return list<string>
	 */
	public function possibleAncestors(string $relativePath): array
	{
		return array_map('strval', array_keys($this->upward($relativePath)['ancestors'], true, true));
	}

	/**
	 * The discovery records of the renderers whose engine renders this template: its own and those of every template
	 * above it.
	 *
	 * @return list<array{class: string, kind: string, view: string|null, template: string, possible: bool}> each with the template carrying it; `possible` where only a tag whose target is computed may reach this one from it
	 */
	public function renderingRecordsReaching(string $relativePath): array
	{
		return $this->upward($relativePath)['records'];
	}

	/**
	 * The templates nothing is known to render or include through which this one is reached, itself included.
	 *
	 * @return list<string>
	 */
	public function rootsWithoutRenderer(string $relativePath): array
	{
		$roots = [];
		$reaching = $this->ancestors($relativePath);
		$reaching[] = $relativePath;
		foreach ($reaching as $template) {
			if ($this->edgeIndex->incomingEdges($template) === []) {
				$roots[$template] = true;
			}
		}

		$roots = array_keys($roots);
		sort($roots, SORT_STRING);

		return $roots;
	}

	/**
	 * @return array{ancestors: array<string, bool>, records: list<array{class: string, kind: string, view: string|null, template: string, possible: bool}>} `ancestors`: template => whether only possible
	 */
	private function upward(string $relativePath): array
	{
		if (isset($this->upward[$relativePath])) {
			return $this->upward[$relativePath];
		}

		$ancestors = [];
		$records = [];
		$queue = [$relativePath];
		$possibleQueue = [];
		while ($queue !== [] || $possibleQueue !== []) {
			// What is certain first, so a template reached both ways is walked as certain.
			$possible = $queue === [];
			$current = $possible ? array_pop($possibleQueue) : array_pop($queue);
			if ($possible) {
				if (isset($ancestors[$current])) {
					continue;
				}

				$ancestors[$current] = true;
			}

			foreach ($this->edgeIndex->incomingEdges($current) as $edge) {
				$includer = $edge['includer'];
				if ($edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY) {
					$marker = $edge['site']->getRawTarget();
					$parts = explode(':', $marker, 2);
					$records[$includer . "\0" . $marker . "\0" . $current] = [
						'class' => $includer,
						'kind' => $parts[0],
						'view' => $parts[1] ?? null,
						'template' => $current,
						'possible' => $possible,
					];

					continue;
				}

				if (isset($ancestors[$includer])) {
					continue;
				}

				if ($possible || $edge['site']->isPossible()) {
					$possibleQueue[] = $includer;

					continue;
				}

				$ancestors[$includer] = false;
				$queue[] = $includer;
			}
		}

		ksort($ancestors, SORT_STRING);
		ksort($records, SORT_STRING);

		return $this->upward[$relativePath] = ['ancestors' => $ancestors, 'records' => array_values($records)];
	}

	/**
	 * The templates outside the analysed paths this one reads the header of.
	 *
	 * @return list<string>
	 */
	public function outsideReads(string $relativePath): array
	{
		return $this->edgeIndex->outsideReads($relativePath);
	}

	public function outsideDigest(string $relativePath): string
	{
		return $this->universe->outsideDigest($relativePath);
	}

	public function digest(string $relativePath): string
	{
		$component = $this->componentOf()[$relativePath] ?? null;
		if ($component === null) {
			return 'outside';
		}

		if (isset($this->digests[$component])) {
			return $this->digests[$component];
		}

		$lines = [];
		foreach ($this->members[$component] as $member) {
			foreach ($this->edgeIndex->incomingEdges($member) as $edge) {
				$site = $edge['site'];
				$lines[] = implode(
					"\x1f",
					[
						'in',
						$member,
						$edge['includer'],
						$site->getTag(),
						$site->getKind(),
						$site->getRawTarget(),
						$site->getBlock() ?? '',
						$site->isPossible() ? 'possible' : '',
						$site->getProvided() === null ? '' : sha1(serialize($site->getProvided())),
					],
				);
			}

			foreach ($this->edgeIndex->autoLayoutAncestors($member) as $layout) {
				$lines[] = implode("\x1f", ['layout', $member, $layout]);
			}

			if ($this->discoveryStore !== null) {
				$lines[] = implode(
					"\x1f",
					[
						'records',
						$member,
						sha1(serialize([
							$this->discoveryStore->recordsForTemplate($member),
							$this->discoveryStore->bindingsForTemplate($member),
							$this->discoveryStore->openLayoutsForTemplate($member),
						])),
					],
				);
			}
		}

		sort($lines, SORT_STRING);

		return $this->digests[$component] = sha1(implode("\n", $lines));
	}

	/**
	 * @return array<string, string>
	 */
	private function componentOf(): array
	{
		if ($this->componentOf !== null) {
			return $this->componentOf;
		}

		$templates = [];
		foreach ($this->universe->files() as $file) {
			$templates[$this->universe->relativePath($file)] = true;
		}

		/** @var array<string, array<string, true>> $adjacent */
		$adjacent = [];
		foreach (array_keys($templates) as $template) {
			$adjacent[$template] ??= [];
			$neighbours = $this->edgeIndex->autoLayoutAncestors($template);
			foreach ($this->edgeIndex->incomingEdges($template) as $edge) {
				if ($edge['site']->getKind() !== IncludeTarget::KIND_DISCOVERY) {
					$neighbours[] = $edge['includer'];
				}
			}

			foreach ($this->edgeIndex->outgoingSites($template) as $site) {
				$resolvedPath = $site->getResolvedPath();
				if ($resolvedPath !== null && $this->edgeIndex->targetExists($site)) {
					$neighbours[] = $resolvedPath;
				}
			}

			foreach ($neighbours as $neighbour) {
				if (!isset($templates[$neighbour])) {
					continue; // @codeCoverageIgnore the edge index names analysed templates only
				}

				$adjacent[$template][$neighbour] = true;
				$adjacent[$neighbour][$template] = true;
			}
		}

		$componentOf = [];
		$sorted = array_keys($templates);
		sort($sorted, SORT_STRING);
		foreach ($sorted as $start) {
			if (isset($componentOf[$start])) {
				continue;
			}

			$members = [];
			$queue = [$start];
			$componentOf[$start] = $start;
			while ($queue !== []) {
				$current = array_pop($queue);
				$members[] = $current;
				foreach (array_keys($adjacent[$current] ?? []) as $neighbour) {
					if (!isset($componentOf[$neighbour])) {
						$componentOf[$neighbour] = $start;
						$queue[] = $neighbour;
					}
				}
			}

			sort($members, SORT_STRING);
			$this->members[$start] = $members;
		}

		return $this->componentOf = $componentOf;
	}

}
