<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWriteIndex;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\TemplatePropertyJudge;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\OrphanTemplates;
use OriPhpstan\Nette\Support\AheadAnswers;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Support\StoringFileReader;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\FirstPartyFileReader;
use OriPhpstan\Trace\Support\ForkedRunner;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use OriPhpstan\Trace\Support\SpawnedJob;
use OriPhpstan\Trace\Support\SpawnedRunner;
use OriPhpstan\Trace\Support\TokenFactsStore;
use PHPStan\File\FileExcluder;
use PHPStan\Reflection\ReflectionProvider;
use function array_chunk;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_array;
use function is_dir;
use function is_file;
use function is_readable;
use function ksort;
use function sort;
use function substr;
use function substr_compare;
use const SORT_STRING;

/**
 * The only writer of the discovery store: builds it before the first parse of a run, from the configured paths minus
 * the excluded ones, consuming no analysis result.
 */
final class PreAnalysisIndexBuilder
{

	/** Below this many units to compute per worker, a fork costs more than it saves. */
	private const UNITS_PER_WORKER = 16;

	/** Below this many units to compute per worker, a spawned worker's boot costs more CPU than it saves. */
	private const NON_RENDERING_UNITS_PER_SPAWNED_WORKER = 128;

	private const WALKED_UNITS_PER_SPAWNED_WORKER = 32;

	/** Marks a job storing the readers' facts of a file, which no unit name starts with. */
	private const STORE_JOB = "\0";

	private const AHEAD_JOB = "\1";

	/** The workers take their jobs under one lock. */
	private const FILES_PER_STORE_JOB = 8;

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

	private ?OutsideTemplateWriteIndex $outsideWrites;

	private ?ConfiguredCalls $configured;

	private FileReplacement $replacement;

	/** Whether the store had the facts of no unit when the build began. */
	private bool $fromNothing = false;

	/** @var list<AheadAnswers> */
	private array $ahead;

	/**
	 * @param list<string> $paths
	 * @param list<FirstPartyFileReader> $readers
	 * @param list<AheadAnswers> $ahead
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
		int $walkedUnitsPerSpawnedWorker = self::WALKED_UNITS_PER_SPAWNED_WORKER,
		?OutsideTemplateWriteIndex $outsideWrites = null,
		?ConfiguredCalls $configured = null,
		?FileReplacement $replacement = null,
		array $ahead = []
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->ahead = $ahead;
		$this->configured = $configured;
		$this->outsideWrites = $outsideWrites;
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
			// A trait's or an interface's body only runs as part of a class: no render is attributed to it.
			if (!$this->isRenderSideClass($className, $declaredAsClass)) {
				continue;
			}

			$facts = $this->recordSource->factsFor($className);
			$this->recordSource->release($this->keptFiles);
			$renderers[$className] = $facts;
			// Not a renderer, outside the first-party paths, or a class reflection cannot find: not indexed.
			$discovery = $facts->getDiscovery();
			if ($discovery === null) {
				continue;
			}

			$linkedClasses[] = $className;
			$discovered[$className] = $discovery;
			foreach (DiscoveryRecords::forClass($className, $facts) as $relPath => $records) {
				foreach ($records as $record) {
					$recordsByTemplate[$relPath][] = $record;
				}
			}
		}

		// A file declaring no class-like may be a script, a renderer of its own named by its path.
		foreach ($scriptFiles as $file) {
			$name = $this->recordSource->scriptName($file);
			$facts = $this->recordSource->factsFor($name);
			$this->recordSource->release($this->keptFiles);
			$discovery = $facts->getDiscovery();
			if ($discovery === null) {
				continue;
			}

			$linkedClasses[] = $name;
			$discovered[$name] = $discovery;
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

		if ($this->outsideWrites !== null) {
			$openRenders = [];
			ksort($discovered, SORT_STRING);
			foreach ($discovered as $discovery) {
				foreach ($discovery->getOpenRenders() as $render) {
					$openRenders[] = $render;
				}
			}

			$this->outsideWrites->build($files, array_keys($renderers), $openRenders);
		}

		// The coordinator keeps none of the walks: the facts are cached, and its workers walk on their own.
		$this->recordSource->release();
	}

	/**
	 * Reads each file once ahead of the walks, in path order: by the readers of every file, and for the facts of the
	 * class-likes and the script it declares that render nothing.
	 *
	 * @param list<string> $files
	 * @param array<string, bool|null> $classNames
	 * @param array<string, true>|null $rendering the units the workers ahead found rendering; null where no worker ran,
	 *   and the readers did not either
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

	/**
	 * Workers compute and store the units' facts the store lacks, forked ones the storing readers' work too; this
	 * process runs the other readers meanwhile and the storing ones after, over what the workers stored.
	 *
	 * @param list<string> $units
	 * @param list<string>|null $readerFiles
	 * @return array<string, true>|null the units found rendering where the workers and the readers ran; null where they
	 *   did not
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

		if ($readerFiles !== null) {
			$this->fromNothing = $pending === $units;
		}

		if ($readerFiles === null && $pending !== [] && $this->configured !== null) {
			// The walks ask for the names: read here, no worker parses the containers.
			$this->configured->methodNames();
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

			[$storing, $others] = $this->storingReaders();
			$stored = [];
			if ($readerFiles !== null && $storing !== []) {
				$stored = self::storeJobs([...$readerFiles, ...$this->templateFiles()]);
				$meanwhile = function () use ($readerFiles, $others): void {
					$this->readAll($readerFiles, $others);
				};
			}

			$ofFile = [];
			$alone = $pending;
			if ($stored !== []) {
				$isPending = array_fill_keys($pending, true);
				foreach ($readerFiles as $file) {
					foreach ($this->scanner->declarationsIn($file) as [$className]) {
						if (isset($isPending[$className])) {
							$ofFile[$file][] = $className;
							unset($isPending[$className]);
						}
					}
				}

				foreach ($readerFiles as $file) {
					$name = $this->recordSource->scriptName($file);
					if (isset($isPending[$name])) {
						$ofFile[$file][] = $name;
						unset($isPending[$name]);
					}
				}

				$alone = array_map('strval', array_keys($isPending));
			}

			$ahead = $this->ahead;
			$found = $forked->run(
				[
					...$stored,
					...($readerFiles === null ? $this->aheadJobs(false) : []),
					...$alone,
					...($readerFiles === null && $this->fromNothing ? $this->aheadJobs(true) : []),
				],
				static function (string $unit) use ($job, $kind, $storing, $ofFile, $ahead) {
					if ($unit[0] === self::AHEAD_JOB) {
						PhpstanRuntimeStubs::ensureLoaded();
						[$answers, $question] = explode("\0", substr($unit, 1), 2);
						$ahead[(int) $answers]->settle($question);

						return true;
					}

					if ($unit[0] !== self::STORE_JOB) {
						return $job->run(PreAnalysisFactsJob::job($kind, $unit));
					}

					$facts = [];
					foreach (explode("\0", substr($unit, 1)) as $file) {
						foreach ($storing as $reader) {
							$reader->store($file);
						}

						foreach ($ofFile[$file] ?? [] as $declared) {
							$facts[$declared] = $job->run(PreAnalysisFactsJob::job($kind, $declared));
						}
					}

					return $facts;
				},
				$workers,
				$meanwhile,
			);
			$results = [];
			foreach ($found as $unit => $result) {
				if (is_array($result)) {
					$results += $result;
				} else {
					$results[$unit] = $result;
				}
			}

			if ($stored !== []) {
				$this->readAll($readerFiles, $storing);
			}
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
		foreach ($pending as $index => $unit) {
			if (($forked !== null ? $results[$unit] : $results[$index]) === false) {
				$rendering[$unit] = true;
			}
		}

		return $rendering;
	}

	/**
	 * The readers whose work on a file a worker can do, and the others.
	 *
	 * @return array{list<StoringFileReader>, list<FirstPartyFileReader>}
	 */
	private function storingReaders(): array
	{
		$storing = [];
		$others = [];
		foreach ($this->readers as $reader) {
			if ($reader instanceof StoringFileReader) {
				$storing[] = $reader;
			} else {
				$others[] = $reader;
			}
		}

		return [$storing, $others];
	}

	/**
	 * @return list<string>
	 */
	private function aheadJobs(bool $late): array
	{
		$jobs = [];
		foreach ($this->ahead as $index => $answers) {
			foreach ($late ? $answers->lateQuestions() : $answers->questions() as $question) {
				$jobs[] = self::AHEAD_JOB . $index . "\0" . $question;
			}
		}

		return $jobs;
	}

	/**
	 * @return list<string>
	 */
	private function templateFiles(): array
	{
		$files = [];
		foreach ($this->universe->files() as $file) {
			if (!$this->isExcluded($file)) {
				$files[] = $file;
			}
		}

		return $files;
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private static function storeJobs(array $files): array
	{
		return array_map(
			static fn (array $files): string => self::STORE_JOB . implode("\0", $files),
			array_chunk($files, self::FILES_PER_STORE_JOB),
		);
	}

	/**
	 * @param list<string> $files
	 * @param list<FirstPartyFileReader>|null $readers null for every reader
	 */
	private function readAll(array $files, ?array $readers = null): void
	{
		sort($files);
		foreach ($files as $file) {
			foreach ($readers ?? $this->readers as $reader) {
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

	/**
	 * The templates that get a store file, possibly empty, so each can reference its discovery class from its first
	 * parse: the configured templates minus the excluded ones.
	 *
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
			// Every class-like, not just the file's first: a class moved into a file declaring one is analysed too.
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

			// A configured path is a file, a directory, or neither.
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

		return $this->replacement->analysedFiles($files);
	}

	private function isRenderSideClass(string $className, ?bool $declaredAsClass): bool
	{
		// The single declaration answers without reflection, which would parse every file in the coordinator every run.
		if ($declaredAsClass !== null) {
			return $declaredAsClass;
		}

		// An unloadable class beside a real renderer is skipped, never fatal.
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
