<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use OriPhpstan\Trace\Support\SpawnedJob;
use function explode;

// A unit of the pre-analysis build computed ahead of it (PreAnalysisIndexBuilder::computeAhead()), in a worker forked or
// spawned: its facts found without a walk, or walked, stored for the build to read.
final class PreAnalysisFactsJob implements SpawnedJob
{

	public const WALK = 'walk';

	public const NON_RENDERING = 'nonRendering';

	private DiscoveryRecordSource $recordSource;

	private int $keptFiles;

	public function __construct(DiscoveryRecordSource $recordSource, int $keptFiles = 0)
	{
		$this->recordSource = $recordSource;
		$this->keptFiles = $keptFiles;
	}

	public static function job(string $kind, string $unit): string
	{
		return $kind . "\0" . $unit;
	}

	// Whether the unit has facts found without a walk: false for one that renders.
	public function run(string $job): bool
	{
		PhpstanRuntimeStubs::ensureLoaded();
		[$kind, $unit] = explode("\0", $job, 2);
		$hasFacts = $kind === self::WALK || $this->recordSource->nonRenderingFactsFor($unit) !== null;
		if ($kind === self::WALK) {
			$this->recordSource->factsFor($unit);
		}

		$this->recordSource->release($this->keptFiles);

		return $hasFacts;
	}

}
