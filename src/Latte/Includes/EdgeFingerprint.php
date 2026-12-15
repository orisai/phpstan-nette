<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function implode;
use function ksort;
use function sha1;
use function sort;
use function strcmp;
use function usort;
use const SORT_STRING;

final class EdgeFingerprint
{

	private function __construct()
	{
	}

	/**
	 * The value of a file's exported edge fingerprint constant, which its dependents diff.
	 *
	 * @param list<IncludeTarget> $outgoingSites this file's own outgoing include-family sites, never incoming edges
	 * @param array<string, string> $topLevelVars
	 * @param list<string> $topLevelDefaults
	 * @param string $siteScopeSliceHash the hash of this file's own SiteScopeStore slice
	 * @param array<string, string> $templateTypeVars the merged property shape of every reachable `{templateType}` class
	 */
	public static function compute(
		array $outgoingSites,
		array $topLevelVars,
		array $topLevelDefaults,
		string $siteScopeSliceHash,
		array $templateTypeVars = []
	): string
	{
		usort($outgoingSites, static function (IncludeTarget $a, IncludeTarget $b): int {
			$byLine = $a->getLatteLine() <=> $b->getLatteLine();
			if ($byLine !== 0) {
				return $byLine;
			}

			$byTag = strcmp($a->getTag(), $b->getTag());
			if ($byTag !== 0) {
				return $byTag;
			}

			$byRawTarget = strcmp($a->getRawTarget(), $b->getRawTarget());
			if ($byRawTarget !== 0) {
				return $byRawTarget;
			}

			$byArgsSource = strcmp($a->getArgsSource(), $b->getArgsSource());
			if ($byArgsSource !== 0) {
				return $byArgsSource;
			}

			$byKind = strcmp($a->getKind(), $b->getKind());
			if ($byKind !== 0) {
				return $byKind;
			}

			$byResolvedPath = strcmp($a->getResolvedPath() ?? "\x00", $b->getResolvedPath() ?? "\x00");
			if ($byResolvedPath !== 0) {
				return $byResolvedPath; // @codeCoverageIgnore the resolved path follows from the target, the kind and the file
			}

			return strcmp($a->getBlock() ?? "\x00", $b->getBlock() ?? "\x00");
		});

		$lines = [];
		foreach ($outgoingSites as $site) {
			$lines[] = implode("\x1f", [
				$site->getTag(),
				$site->getKind(),
				$site->getRawTarget(),
				$site->getResolvedPath() ?? "\x00",
				$site->getArgsSource(),
				$site->getBlock() ?? "\x00",
			]);
		}

		ksort($topLevelVars, SORT_STRING);
		$varLines = [];
		foreach ($topLevelVars as $name => $type) {
			$varLines[] = $name . "\x1f" . $type;
		}

		sort($topLevelDefaults, SORT_STRING);

		ksort($templateTypeVars, SORT_STRING);
		$templateTypeVarLines = [];
		foreach ($templateTypeVars as $name => $type) {
			$templateTypeVarLines[] = $name . "\x1f" . $type;
		}

		$payload = implode("\n", $lines)
			. "\x1e" . implode("\n", $varLines)
			. "\x1e" . implode("\n", $topLevelDefaults)
			. "\x1e" . $siteScopeSliceHash
			. "\x1e" . implode("\n", $templateTypeVarLines);

		return sha1($payload);
	}

}
