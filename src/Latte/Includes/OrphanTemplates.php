<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Trace\Support\FilePaths;
use OriPhpstan\Trace\VendorBoundary;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function basename;
use function dirname;
use function lcfirst;
use function sort;
use function strrpos;
use function substr;
use const SORT_STRING;

/**
 * The templates certainly reported as orphans (`TemplateTypeChecker`), told per template before the analysis.
 */
final class OrphanTemplates
{

	private DiscoveryStore $store;

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	private VendorBoundary $boundary;

	private bool $enabled;

	/** @var array<string, bool> */
	private array $memo = [];

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		DiscoveryStore $store,
		TemplateEdgeIndex $index,
		LatteUniverse $universe,
		array $firstPartyPaths,
		bool $enabled,
		bool $discoveryStoreEnabled
	)
	{
		$this->store = $store;
		$this->index = $index;
		$this->universe = $universe;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->enabled = $enabled && $discoveryStoreEnabled;
	}

	/**
	 * The templates a renderer may render without a record: every existing candidate of a renderer, and every template of
	 * a directory holding a convention candidate named after its class, as the name may be set from outside the class.
	 *
	 * @param array<string, DiscoveryFact> $discoveries by renderer
	 * @param list<string> $templates every template, project-relative
	 * @return list<string>
	 */
	public static function renderedRoots(array $discoveries, array $templates): array
	{
		$roots = [];
		$conventionDirectories = [];
		foreach ($discoveries as $className => $discovery) {
			$candidateLists = $discovery->getViewCandidates();
			$candidateLists[] = $discovery->getLayoutCandidates();
			$defaultBasename = lcfirst(self::shortClassName($className)) . '.latte';
			foreach ($candidateLists as $candidates) {
				foreach ($candidates as $candidate) {
					$path = $candidate->getPath();
					if (FilePaths::isAbsolute($path)) {
						continue;
					}

					if ($candidate->exists()) {
						$roots[$path] = true;
					}

					if (
						$candidate->getKind() === CandidatePath::KIND_CONVENTION
						&& basename($path) === $defaultBasename
					) {
						$conventionDirectories[dirname($path)] = true;
					}
				}
			}
		}

		foreach ($templates as $template) {
			if (isset($conventionDirectories[dirname($template)])) {
				$roots[$template] = true;
			}
		}

		$roots = array_keys($roots);
		sort($roots, SORT_STRING);

		return $roots;
	}

	public function isCertain(string $projectRelativePath): bool
	{
		if (array_key_exists($projectRelativePath, $this->memo)) {
			return $this->memo[$projectRelativePath];
		}

		return $this->memo[$projectRelativePath] = $this->certain($projectRelativePath);
	}

	private function certain(string $projectRelativePath): bool
	{
		if (
			!$this->enabled
			|| !$this->boundary->isFirstParty($this->universe->projectPath($projectRelativePath))
		) {
			return false;
		}

		$roots = $this->store->renderedRoots();
		if ($roots === null || $this->store->allLinkedTemplates() === []) {
			return false;
		}

		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while ($queue !== []) {
			$template = array_pop($queue);
			if (isset($roots[$template])) {
				return false;
			}

			$edges = [...$this->index->incomingEdges($template), ...$this->index->possibleEdges($template)];
			foreach ($edges as $edge) {
				// A discovery marker names its renderer, a binding the class handing the template to a library.
				if (
					$edge['site']->getKind() === IncludeTarget::KIND_DISCOVERY
					|| $edge['site']->getProvided() !== null
				) {
					return false;
				}

				if (!isset($visited[$edge['includer']])) {
					$visited[$edge['includer']] = true;
					$queue[] = $edge['includer'];
				}
			}
		}

		return true;
	}

	private static function shortClassName(string $className): string
	{
		$separator = strrpos($className, '\\');

		return $separator === false ? $className : substr($className, $separator + 1);
	}

}
