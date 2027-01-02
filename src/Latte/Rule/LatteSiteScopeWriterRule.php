<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use Nette\Utils\Strings;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\RerunValueExtension;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_intersect_assoc;
use function array_key_exists;
use function array_keys;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function max;
use function realpath;
use function rtrim;
use function sort;
use function sprintf;
use function strtr;
use const SORT_STRING;

/**
 * @implements Rule<CollectedDataNode>
 */
final class LatteSiteScopeWriterRule implements Rule
{

	public const IDENTIFIER = 'orisai.nette.latte.narrowingStoreChanged';

	private const LISTED_MAX = 10;

	private SiteScopeStore $store;

	private TemplateEdgeIndex $edgeIndex;

	private string $projectRoot;

	private bool $enabled;

	private bool $analysesConfiguredPaths;

	private FileReplacement $replacement;

	/**
	 * @param list<string> $analysedPaths
	 * @param list<string> $analysedPathsFromConfig
	 */
	public function __construct(
		ConfigurationGuard $guard,
		SiteScopeStore $store,
		TemplateEdgeIndex $edgeIndex,
		string $projectRoot,
		array $analysedPaths,
		array $analysedPathsFromConfig,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$guard->validate();
		$this->store = $store;
		$this->edgeIndex = $edgeIndex;
		$this->projectRoot = $projectRoot;
		$this->enabled = $guard->isLatteNarrowingEnabled();
		// Without paths in the configuration PHPStan takes the analysed ones for the whole project.
		$this->analysesConfiguredPaths = $analysedPathsFromConfig === []
			|| self::normalisePaths($analysedPaths) === self::normalisePaths($analysedPathsFromConfig);
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		if ($this->replacement->getCopy() !== null) {
			return $this->outdated($node);
		}

		$scope->trackValueDependency(RerunValueExtension::class, self::class);

		// Reused collected-data errors skip this rule: a run which wrote also tracks a written file, so it is never reused.
		$scope->trackDirectoryDependency($this->store->directory(), 'LatteSlice_*.php');

		// Uncaught: the finalizer reports a throwable of a CollectedDataNode rule as an internal error.
		[$analysed, $changed, $pruned] = $this->write($node);
		if ($changed === [] && $pruned === []) {
			return [];
		}

		$scope->trackFileDependency(
			$changed !== [] ? $this->store->slicePath($changed[0]) : $this->store->directory() . '/' . $pruned[0],
		);

		// Non-ignorable: a baseline or ignoreErrors entry would hide a stale store from CI for good.
		$builder = RuleErrorBuilder::message($this->changedMessage($changed, $pruned))
			->identifier(self::IDENTIFIER)
			->line(1)
			->tip($this->runsTip($changed))
			->nonIgnorable();

		$anchor = $changed[0] ?? $analysed[0] ?? null;
		$anchorFile = $anchor !== null ? $this->store->slicePath($anchor) : $this->store->firstSlicePath();
		if ($anchorFile !== null) {
			$builder->file($anchorFile);
		}

		return [$builder->build()];
	}

	/**
	 * What a run of the saved files writes, read off the temporary copy, only reported.
	 *
	 * @return list<IdentifierRuleError>
	 */
	private function outdated(CollectedDataNode $node): array
	{
		$outdated = $this->store->outdatedIncluders(...$this->captured($node));
		if ($outdated === []) {
			return [];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'The Latte narrowing store does not hold what %d including %s: %s.',
				count($outdated),
				count($outdated) === 1 ? 'template passes' : 'templates pass',
				$this->capped($outdated),
			))
				->identifier(self::IDENTIFIER)
				->file($this->store->slicePath($outdated[0]))
				->line(1)
				->tip(
					'The templates included there are not judged with the types of the edit. Save the file and run PHPStan'
						. ' without --tmp-file to update the store.',
				)
				->nonIgnorable()
				->build(),
		];
	}

	/**
	 * @return array{list<string>, list<string>, list<string>}
	 */
	private function write(CollectedDataNode $node): array
	{
		[$includerRels, $entries] = $this->captured($node);

		// The only writer: CollectedDataNode rules run once, in the main process, after the workers' data is merged.
		$changed = $this->store->replaceForIncluders($includerRels, $entries);
		$pruned = $this->store->pruneDeletedIncluders(
			$this->projectRoot,
			$includerRels,
			$this->analysesConfiguredPaths && $includerRels !== [],
		);

		return [$includerRels, $changed, $pruned];
	}

	/**
	 * @return array{list<string>, array<string, array{sha: string, vars: array<string, string>, args: array<string, string>}>}
	 */
	private function captured(CollectedDataNode $node): array
	{
		$includers = [];
		$entries = [];

		// An analysed includer with no anchor left must still clear its entries, so analysed is not read from captures.
		foreach (SentText::decode($node->get(LatteAnalyzedFileMarkerCollector::class)) as $perFile) {
			foreach ($perFile as $relPath) {
				$includers[$relPath] = true;
			}
		}

		foreach (SentText::decode($node->get(LatteEdgeScopeCollector::class)) as $perFile) {
			foreach ($perFile as $captured) {
				$includerRel = $this->includerRel($captured['key']);
				if ($includerRel === null) {
					continue;
				}

				$includers[$includerRel] = true;
				// Sites of one line and target share their key: only what all of them pass is known of each
				$same = $entries[$captured['key']] ?? $captured;
				$entries[$captured['key']] = [
					'sha' => $captured['sha'],
					'vars' => array_intersect_assoc($captured['vars'], $same['vars']),
					'args' => array_intersect_assoc($captured['args'], $same['args']),
				];
			}
		}

		$includerRels = array_keys($includers);
		sort($includerRels, SORT_STRING);

		return [$includerRels, $entries];
	}

	/**
	 * @param list<string> $changed
	 * @param list<string> $pruned
	 */
	private function changedMessage(array $changed, array $pruned): string
	{
		$parts = [];
		if ($changed !== []) {
			$parts[] = sprintf(
				'The Latte narrowing store changed for %d including %s: %s.',
				count($changed),
				count($changed) === 1 ? 'template' : 'templates',
				$this->capped($changed),
			);
		}

		if ($pruned !== []) {
			$parts[] = sprintf(
				'The Latte narrowing store removed %d %s of deleted templates: %s.',
				count($pruned),
				count($pruned) === 1 ? 'slice' : 'slices',
				$this->capped($pruned),
			);
		}

		$parts[] = 'Run PHPStan again until this error is gone, then commit the regenerated store files.';

		return implode(' ', $parts);
	}

	/**
	 * How many more runs the narrowing change needs, one include step per run: the longest chain of includes below a
	 * changed template plus one; unknown through a block include or a cycle.
	 *
	 * @param list<string> $changed
	 */
	private function runsTip(array $changed): string
	{
		$tip = 'A template whose narrowing changed passes it on to the templates it includes on the next run, one include'
			. ' step per run';
		$heights = [];
		$longest = 0;
		foreach ($changed as $includer) {
			foreach ($this->edgeIndex->outgoingSites($includer) as $site) {
				$height = $this->height($site, $heights, []);
				if ($height === null) {
					return $tip . '; the includes below a changed template include blocks or form a cycle, so how many runs'
						. ' remain is not known.';
				}

				$longest = max($longest, $height);
			}
		}

		$runs = $longest + 1;

		return sprintf(
			'%s: at most %d more %s, by the longest chain of includes below a changed template.',
			$tip,
			$runs,
			$runs === 1 ? 'run' : 'runs',
		);
	}

	/**
	 * The runs the target of an include may still change what it captures: none for a template including nothing, one
	 * more than its own targets otherwise; null for a block include or a cycle.
	 *
	 * @param array<string, int|null> $heights
	 * @param array<string, true> $visiting
	 */
	private function height(IncludeTarget $site, array &$heights, array $visiting): ?int
	{
		if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK) {
			return null;
		}

		$target = $site->getResolvedPath();
		if ($target === null) {
			return 0;
		}

		if (isset($visiting[$target])) {
			return null;
		}

		if (array_key_exists($target, $heights)) {
			return $heights[$target];
		}

		$visiting[$target] = true;
		$height = 0;
		foreach ($this->edgeIndex->outgoingSites($target) as $next) {
			$below = $this->height($next, $heights, $visiting);
			if ($below === null) {
				return $heights[$target] = null;
			}

			$height = max($height, $below + 1);
		}

		return $heights[$target] = $height;
	}

	/**
	 * @param list<string> $items
	 */
	private function capped(array $items): string
	{
		$listed = implode(', ', array_slice($items, 0, self::LISTED_MAX));
		$more = count($items) - self::LISTED_MAX;

		return $more > 0 ? sprintf('%s (+%d more)', $listed, $more) : $listed;
	}

	/**
	 * @param list<string> $paths
	 * @return list<string>
	 */
	private static function normalisePaths(array $paths): array
	{
		$normalised = [];
		foreach ($paths as $path) {
			$real = realpath($path);
			$normalised[] = rtrim(strtr($real !== false ? $real : $path, '\\', '/'), '/');
		}

		$normalised = array_values(array_unique($normalised));
		sort($normalised, SORT_STRING);

		return $normalised;
	}

	private function includerRel(string $key): ?string
	{
		return Strings::before($key, '#');
	}

}
