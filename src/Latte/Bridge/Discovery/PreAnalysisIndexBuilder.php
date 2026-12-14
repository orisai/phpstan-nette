<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\TemplatePropertyJudge;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\OrphanTemplates;
use OriPhpstan\Trace\Support\FirstPartyFileReader;
use OriPhpstan\Trace\Support\ForkedRunner;
use OriPhpstan\Trace\Support\SpawnedJob;
use OriPhpstan\Trace\Support\SpawnedRunner;
use OriPhpstan\Trace\Support\TokenFactsStore;
use PHPStan\File\FileExcluder;
use PHPStan\Reflection\ReflectionProvider;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function is_dir;
use function is_file;
use function is_readable;
use function ksort;
use function sort;
use function substr_compare;
use const SORT_STRING;

// The store's SOLE writer, and it runs ahead of the first parse: every consumer of this store is
// parse-time, so the aggregate-stage writer this replaced was always one run behind and made the
// run's results depend on the previous run's artifact.
//
// Two properties make that placement possible, and both are load-bearing:
// - The universe is the CONFIGURED paths MINUS excludePaths, never the CLI-narrowed analysed set, so
//   a path-narrowing spawn derives the same index as a full run instead of emptying the records it
//   has no authority over. The exclusions are half of that identity, not a refinement of it: the
//   writer this replaces derived its universe from the analysed set, where an excluded fixture class
//   never appeared, and a build that indexed one would claim a link no analysis of this
//   configuration can see. It is also never seeded from the store's own linkedClasses(): reading the
//   previous run's index back in is precisely the cross-run dependency this class exists to remove.
// - Nothing here consumes an analysis result. DiscoveryRecordSource reaches RenderFactsAssembler, which
//   holds a ReflectionProvider and its own parser and takes no Scope, no collected data and no
//   reflection of anything but source files.
final class PreAnalysisIndexBuilder
{

	// Below this many units to compute per worker, a fork costs more than it saves.
	private const UNITS_PER_WORKER = 16;

	// Below this many units to compute per worker, a spawned worker booting the configuration costs more CPU than it
	// takes off this process: on the benchmark a boot costs 0.5 s, the facts of a unit found without a walk 3 ms here and
	// 4 ms in a subprocess, a walked unit's 11 ms and 24 ms; more walks per worker won no wall time
	// (docs/internals/performance.md#pre-analysis-without-forks).
	private const NON_RENDERING_UNITS_PER_SPAWNED_WORKER = 128;

	private const WALKED_UNITS_PER_SPAWNED_WORKER = 32;

	/** @var list<string> */
	private array $paths;

	private DiscoveryStore $store;

	private DiscoveryRecordSource $recordSource;

	private ReflectionProvider $reflectionProvider;

	private LatteUniverse $universe;

	private ?FileExcluder $fileExcluder;

	private FileClassScanner $scanner;

	private int $keptFiles;

	/** @var list<FirstPartyFileReader> */
	private array $readers;

	private ?ForkedRunner $runner;

	private ?SpawnedRunner $spawnedRunner;

	private SpawnedJob $job;

	private int $nonRenderingUnitsPerSpawnedWorker;

	private int $walkedUnitsPerSpawnedWorker;

	private ?TemplatePropertyJudge $templateProperties;

	/**
	 * @param list<string> $paths
	 * @param list<FirstPartyFileReader> $readers
	 */
	public function __construct(
		array $paths,
		DiscoveryStore $store,
		DiscoveryRecordSource $recordSource,
		ReflectionProvider $reflectionProvider,
		LatteUniverse $universe,
		?FileExcluder $fileExcluder = null,
		int $keptFiles = 0,
		array $readers = [],
		?TokenFactsStore $tokenFacts = null,
		?ForkedRunner $runner = null,
		?TemplatePropertyJudge $templateProperties = null,
		?SpawnedRunner $spawnedRunner = null,
		?SpawnedJob $job = null,
		int $nonRenderingUnitsPerSpawnedWorker = self::NON_RENDERING_UNITS_PER_SPAWNED_WORKER,
		int $walkedUnitsPerSpawnedWorker = self::WALKED_UNITS_PER_SPAWNED_WORKER
	)
	{
		$this->templateProperties = $templateProperties;
		$this->paths = $paths;
		$this->store = $store;
		$this->recordSource = $recordSource;
		$this->reflectionProvider = $reflectionProvider;
		$this->universe = $universe;
		$this->fileExcluder = $fileExcluder;
		$this->scanner = new FileClassScanner($tokenFacts);
		$this->keptFiles = $keptFiles;
		$this->readers = $readers;
		$this->runner = $runner;
		$this->spawnedRunner = $spawnedRunner;
		$this->job = $job ?? new PreAnalysisFactsJob($recordSource, $keptFiles);
		$this->nonRenderingUnitsPerSpawnedWorker = $nonRenderingUnitsPerSpawnedWorker;
		$this->walkedUnitsPerSpawnedWorker = $walkedUnitsPerSpawnedWorker;
	}

	public function build(): void
	{
		$recordsByTemplate = [];
		$linkedClasses = [];
		$renderers = [];
		$discovered = [];
		$files = $this->phpFiles();
		$classNames = $this->universe($files);
		$scriptFiles = $this->scriptFiles($files);
		$rendering = $this->computeAhead($this->readAheadUnits($files, $classNames), $files);
		$this->readAhead($files, $classNames, $rendering);
		$this->computeAhead($this->walkUnits($classNames, $scriptFiles), null);

		foreach ($classNames as $className => $declaredAsClass) {
			// Discovery describes render-side CLASSES, and a trait's or an interface's body only ever
			// runs as part of the class using it. A universe admitting them would index names no
			// analysis of this configuration can attribute a render to.
			if (!$this->isRenderSideClass($className, $declaredAsClass)) {
				continue;
			}

			$facts = $this->recordSource->factsFor($className);
			$this->recordSource->release($this->keptFiles);
			$renderers[$className] = $facts;
			// No discovery at all: not a renderer, outside the first-party boundary, or a class
			// reflection cannot find. None of the three may enter the index - the writer's own skip.
			if ($facts->getDiscovery() === null) {
				continue;
			}

			$linkedClasses[] = $className;
			$discovered[$className] = $facts;
			foreach (DiscoveryRecords::forClass($className, $facts) as $relPath => $records) {
				foreach ($records as $record) {
					$recordsByTemplate[$relPath][] = $record;
				}
			}
		}

		// A file declaring no class-like may be a script: its top-level statements and functions render as a renderer
		// of their own, named by its path.
		foreach ($scriptFiles as $file) {
			$name = $this->recordSource->scriptName($file);
			$facts = $this->recordSource->factsFor($name);
			$this->recordSource->release($this->keptFiles);
			if ($facts->getDiscovery() === null) {
				continue;
			}

			$linkedClasses[] = $name;
			$discovered[$name] = $facts;
			foreach (DiscoveryRecords::forClass($name, $facts) as $relPath => $records) {
				foreach ($records as $record) {
					$recordsByTemplate[$relPath][] = $record;
				}
			}
		}

		// Single-writer invariant: this runs once, coordinator-side, before any worker exists.
		$templates = [];
		foreach ($this->universe->files() as $file) {
			$templates[] = $this->universe->relativePath($file);
		}

		$this->store->replaceWith(
			$recordsByTemplate,
			$linkedClasses,
			$this->templateRels(),
			OrphanTemplates::renderedRoots($discovered, $templates),
		);
		if ($this->templateProperties !== null) {
			$this->templateProperties->build($renderers, $files);
		}

		// The coordinator keeps none of the walks: the facts are cached, and its workers walk on their own. Between two
		// classes it keeps up to as many files as PHPStan's own AST cache, so the walks of the classes sharing an
		// ancestor do not each parse it again.
		$this->recordSource->release();
	}

	// Each file is read once ahead of the walks, in the order of its path: by the areas reading every file, and for the
	// classes and the script it declares that render nothing, whose facts need no walk. A walk needing what every file
	// says (the registration index of Forms) then reads it without parsing the files again.

	// $rendering: the units the workers ahead found rendering, which have no facts found without a walk; null where no
	// worker ran, and the readers did not either.

	/**
	 * @param list<string> $files
	 * @param array<string, bool|null> $classNames
	 * @param array<string, true>|null $rendering
	 */
	private function readAhead(array $files, array $classNames, ?array $rendering): void
	{
		sort($files);
		foreach ($files as $file) {
			if ($rendering === null) {
				foreach ($this->readers as $reader) {
					$reader->read($file);
				}
			}

			$declarations = $this->scanner->declarationsIn($file);
			foreach ($declarations as [$className]) {
				if (
					!isset($rendering[$className])
					&& $this->isRenderSideClass($className, $classNames[$className] ?? null)
				) {
					$this->recordSource->nonRenderingFactsFor($className);
					$this->recordSource->release($this->keptFiles);
				}
			}

			if ($declarations === [] && is_readable($file)) {
				$scriptName = $this->recordSource->scriptName($file);
				if (!isset($rendering[$scriptName])) {
					$this->recordSource->nonRenderingFactsFor($scriptName);
					$this->recordSource->release($this->keptFiles);
				}
			}
		}

		foreach ($this->readers as $reader) {
			$reader->finish();
		}
	}

	// The first step of a parallel build: workers compute and store the facts of the units the store does not answer,
	// and the serial build after them reads them. Forked workers fork from the state the serial build has at that point;
	// where this process cannot fork, spawned workers boot the configuration and read what this process stored. The
	// read-ahead's workers start before the readers run, which this process runs meanwhile, because the facts found
	// without a walk read nothing of theirs. Returns the units found rendering, and so with no facts found without a walk
	// to read, where the workers and the readers ran; null where they did not.

	/**
	 * @param list<string> $units
	 * @param list<string>|null $readerFiles
	 * @return array<string, true>|null
	 */
	private function computeAhead(array $units, ?array $readerFiles): ?array
	{
		$forked = $this->runner !== null && $this->runner->getWorkers() > 1 ? $this->runner : null;
		$spawned = $forked === null ? $this->spawnedRunner : null;
		if ($forked === null && $spawned === null) {
			return null;
		}

		$pending = [];
		foreach ($units as $unit) {
			if ($this->recordSource->cachedFactsFor($unit) === null) {
				$pending[] = $unit;
			}
		}

		$kind = $readerFiles === null ? PreAnalysisFactsJob::WALK : PreAnalysisFactsJob::NON_RENDERING;
		$meanwhile = $readerFiles === null ? null : function () use ($readerFiles): void {
			$this->readAll($readerFiles);
		};
		$job = $this->job;
		if ($forked !== null) {
			$workers = $forked->workersFor(count($pending), self::UNITS_PER_WORKER);
			if ($workers < 2) {
				return null;
			}

			$results = $forked->run(
				$pending,
				static fn (string $unit) => $job->run(PreAnalysisFactsJob::job($kind, $unit)),
				$workers,
				$meanwhile,
			);
		} else {
			$workers = $spawned->workersFor(
				count($pending),
				$readerFiles === null ? $this->walkedUnitsPerSpawnedWorker : $this->nonRenderingUnitsPerSpawnedWorker,
			);
			if ($workers < 2) {
				return null;
			}

			$results = array_values($spawned->run(
				array_map(static fn (string $unit): string => PreAnalysisFactsJob::job($kind, $unit), $pending),
				$job,
				$workers,
				$meanwhile,
			));
		}

		if ($readerFiles === null) {
			return null;
		}

		$rendering = [];
		foreach (array_values($results) as $index => $hasFacts) {
			if ($hasFacts === false) {
				$rendering[$pending[$index]] = true;
			}
		}

		return $rendering;
	}

	/**
	 * @param list<string> $files
	 */
	private function readAll(array $files): void
	{
		sort($files);
		foreach ($files as $file) {
			foreach ($this->readers as $reader) {
				$reader->read($file);
			}
		}
	}

	/**
	 * @param list<string> $files
	 * @param array<string, bool|null> $classNames
	 * @return list<string>
	 */
	private function readAheadUnits(array $files, array $classNames): array
	{
		sort($files);
		$units = [];
		foreach ($files as $file) {
			$declarations = $this->scanner->declarationsIn($file);
			foreach ($declarations as [$className]) {
				if ($this->isRenderSideClass($className, $classNames[$className] ?? null)) {
					$units[$className] = true;
				}
			}

			if ($declarations === [] && is_readable($file)) {
				$units[$this->recordSource->scriptName($file)] = true;
			}
		}

		return array_keys($units);
	}

	/**
	 * @param array<string, bool|null> $classNames
	 * @param list<string> $scriptFiles
	 * @return list<string>
	 */
	private function walkUnits(array $classNames, array $scriptFiles): array
	{
		$units = [];
		foreach ($classNames as $className => $declaredAsClass) {
			if ($this->isRenderSideClass($className, $declaredAsClass)) {
				$units[] = $className;
			}
		}

		foreach ($scriptFiles as $file) {
			$units[] = $this->recordSource->scriptName($file);
		}

		return $units;
	}

	// The materialization set the aggregate writer took from LatteAnalyzedFileMarkerCollector - one
	// (possibly empty) store file per template, so DiscoveryRefResolver's file-exists gate lets that
	// template reference its own discovery class from its very first parse. Derived from the same
	// configured universe as the class half, not from the analysed set: a path-narrowing spawn would
	// otherwise materialize only the templates it was pointed at.
	//
	// The excluder is applied HERE rather than inside LatteUniverse because that service answers a
	// different question for TemplateEdgeIndex and ContextResolver - which .latte files EXIST as
	// include targets - and an analysed template including an excluded one must keep resolving it.
	// Only the store's own membership is `%paths%` minus `%excludePaths%`.

	/**
	 * @return list<string>
	 */
	private function templateRels(): array
	{
		$rels = [];
		foreach ($this->universe->files() as $file) {
			if ($this->isExcluded($file)) {
				continue;
			}

			$rels[] = $this->universe->relativePath($file);
		}

		return $rels;
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private function scriptFiles(array $files): array
	{
		$scripts = [];
		foreach ($files as $file) {
			if (is_readable($file) && $this->scanner->declarationsIn($file) === []) {
				$scripts[] = $file;
			}
		}

		sort($scripts, SORT_STRING);

		return $scripts;
	}

	/**
	 * @param list<string> $files
	 * @return array<string, bool|null>
	 */
	private function universe(array $files): array
	{
		$classNames = [];
		foreach ($files as $file) {
			// EVERY class-like, not just the file's first: a class moved into a file that already
			// declares one is a class this configuration analyses like any other, and a first-only
			// universe would drop its records the moment the move happened. An unreadable or
			// untokenizable file names none and contributes nothing.
			foreach ($this->scanner->declarationsIn($file) as [$className, $declaredAsClass]) {
				// A name declared twice is left to reflection, which picks the declaration analysis sees.
				$classNames[$className] = array_key_exists($className, $classNames) ? null : $declaredAsClass;
			}
		}

		ksort($classNames, SORT_STRING);

		return $classNames;
	}

	/**
	 * @return list<string>
	 */
	private function phpFiles(): array
	{
		$files = [];
		foreach ($this->paths as $path) {
			if (is_file($path)) {
				if (substr_compare($path, '.php', -4) === 0 && !$this->isExcluded($path)) {
					$files[] = $path;
				}

				continue;
			}

			// A configured path is a file, a directory, or neither (LatteUniverse's own tolerance).
			if (!is_dir($path)) {
				continue;
			}

			foreach (Finder::findFiles('*.php')->from($path) as $pathname => $fileInfo) {
				if ($this->isExcluded($pathname)) {
					continue;
				}

				$files[] = $pathname;
			}
		}

		return $files;
	}

	private function isRenderSideClass(string $className, ?bool $declaredAsClass): bool
	{
		// The single declaration's kind answers without reflection, which would parse every file in
		// the coordinator on every run. A class reflection cannot resolve still gets no discovery
		// from the walk.
		if ($declaredAsClass !== null) {
			return $declaredAsClass;
		}

		// A file naming something reflection cannot resolve at all - the walk's own tolerance, and
		// the reason an unloadable fixture beside a real renderer is skipped rather than fatal.
		if (!$this->reflectionProvider->hasClass($className)) {
			return false;
		}

		return $this->reflectionProvider->getClass($className)->isClass();
	}

	private function isExcluded(string $file): bool
	{
		$fileExcluder = $this->fileExcluder;

		return $fileExcluder !== null && $fileExcluder->isExcludedFromAnalysing($file);
	}

}
