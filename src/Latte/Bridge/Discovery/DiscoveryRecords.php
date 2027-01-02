<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use function array_keys;
use function strncmp;
use function strpos;
use const DIRECTORY_SEPARATOR;

/**
 * The discovery store records of a class: one per chosen, existing candidate inside the project root.
 *
 * @phpstan-import-type DiscoveryRecord from DiscoveryStore
 */
final class DiscoveryRecords
{

	private function __construct()
	{
	}

	/**
	 * @return array<string, list<DiscoveryRecord>>
	 */
	public static function forClass(string $className, PhpRenderFacts $facts): array
	{
		$discovery = $facts->getDiscovery();
		if ($discovery === null) {
			return [];
		}

		$views = $facts->getViews();

		$recordsByTemplate = [];
		foreach ($discovery->getViewCandidates() as $view => $candidates) {
			// A numeric view name is an int key; the store's record validator accepts a string or null view only.
			$view = (string) $view;
			$viewFact = $views[$view] ?? null;
			// The '' bucket (controls, class-level presenter writes) has no ViewFact: nothing proves its reachability.
			$certainty = $viewFact !== null ? $viewFact->getCertainty() : Certainty::UNKNOWN;

			foreach ($candidates as $candidate) {
				self::append(
					$recordsByTemplate,
					$candidate,
					$className,
					$view === '' ? null : $view,
					$certainty,
				);
			}
		}

		if (self::setsAnUnknownLayout($discovery)) {
			foreach (array_keys($recordsByTemplate) as $relPath) {
				$recordsByTemplate[$relPath][] = [
					'class' => $className,
					'view' => null,
					'kind' => DiscoveryStore::KIND_OPEN_LAYOUT,
					'certainty' => Certainty::UNKNOWN,
				];
			}
		}

		if (self::mayReachALayout($discovery, $facts)) {
			foreach ($discovery->getLayoutCandidates() as $candidate) {
				// The layout channel is view-independent: no per-class fact proves when it renders.
				self::append($recordsByTemplate, $candidate, $className, null, Certainty::UNKNOWN);
			}
		}

		foreach ($discovery->getBindings() as $binding) {
			// A file outside the project root stays absolute: no analysable template can carry its record.
			if (strncmp($binding['path'], DIRECTORY_SEPARATOR, 1) === 0) {
				continue;
			}

			$recordsByTemplate[$binding['path']][] = [
				'class' => $className,
				'view' => null,
				'kind' => DiscoveryStore::KIND_BINDING,
				'certainty' => Certainty::UNKNOWN,
				'binding' => $binding['binding'],
			];
		}

		foreach ($recordsByTemplate as $relPath => $records) {
			foreach ($records as $i => $record) {
				if (
					$record['kind'] !== DiscoveryStore::KIND_BINDING
					&& $record['kind'] !== DiscoveryStore::KIND_OPEN_LAYOUT
					&& RenderContextSelection::isUnrendered($facts, $record['kind'], $record['view'], $relPath)
				) {
					$records[$i]['certainty'] = Certainty::NEVER;
				}
			}

			$recordsByTemplate[$relPath] = self::deduplicate($records);
		}

		return $recordsByTemplate;
	}

	private static function setsAnUnknownLayout(DiscoveryFact $discovery): bool
	{
		foreach ($discovery->getOpaques() as $opaque) {
			if (
				$opaque['reason'] === DiscoveryResolver::DYNAMIC_LAYOUT_REASON
				|| strpos($opaque['reason'], DiscoveryResolver::MISSING_LAYOUT_REASON) === 0
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the class may load a layout: it renders a view, or its discovery or its view set cannot be resolved.
	 */
	private static function mayReachALayout(DiscoveryFact $discovery, PhpRenderFacts $facts): bool
	{
		return self::rendersAView($discovery)
			|| $discovery->getOpaques() !== []
			|| $facts->hasOpenViewSet();
	}

	/**
	 * Whether a view candidate is chosen and exists, one outside the project root included.
	 */
	private static function rendersAView(DiscoveryFact $discovery): bool
	{
		foreach ($discovery->getViewCandidates() as $candidates) {
			foreach ($candidates as $candidate) {
				if ($candidate->isChosen() && $candidate->exists()) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param array<string, list<DiscoveryRecord>> $recordsByTemplate
	 */
	private static function append(
		array &$recordsByTemplate,
		CandidatePath $candidate,
		string $className,
		?string $view,
		string $certainty
	): void
	{
		if (!$candidate->isChosen() || !$candidate->exists()) {
			return;
		}

		// A candidate outside the project root stays absolute: no analysable template can carry its record.
		$path = $candidate->getPath();
		if (strncmp($path, DIRECTORY_SEPARATOR, 1) === 0) {
			return;
		}

		$recordsByTemplate[$path][] = [
			'class' => $className,
			'view' => $view,
			'kind' => $candidate->getKind(),
			'certainty' => $certainty,
		];
	}

	/**
	 * @param list<DiscoveryRecord> $records
	 * @return list<DiscoveryRecord>
	 */
	private static function deduplicate(array $records): array
	{
		$deduplicated = [];
		foreach ($records as $record) {
			$key = $record['class'] . "\x00" . ($record['view'] ?? "\x01") . "\x00" . $record['kind']
				. "\x00" . $record['certainty'] . "\x00" . ($record['binding'] ?? '');
			$deduplicated[$key] = $record;
		}

		$result = [];
		foreach ($deduplicated as $record) {
			$result[] = $record;
		}

		return $result;
	}

}
