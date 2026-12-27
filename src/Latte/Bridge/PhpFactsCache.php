<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\TemplateDirectoryListing;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use OriPhpstan\Nette\Support\NamedPath;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\FileRecords;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PHPStan\Reflection\ReflectionProvider;
use function array_key_exists;
use function assert;
use function count;
use function get_class;
use function is_array;
use function is_bool;
use function is_string;
use function sort;
use const SORT_STRING;

/**
 * @phpstan-import-type FactsArrayShape from PhpRenderFacts
 */
final class PhpFactsCache
{

	/** The version of the facts' shape and meaning: an envelope of any other version is stale. */
	public const FORMAT_VERSION = 86;

	private const NAMESPACE_PREFIX = 'phpfacts|';

	/**
	 * The one hash an entry is stored under, by class name: it is validated by rehashing its own recorded read set,
	 * known only once the facts are computed.
	 */
	private const ENVELOPE_HASH = 'envelope';

	/** The record of a read-set file that could not be read, equal to no real one: the entry stays stale. */
	private const UNREADABLE_SENTINEL = "\0unreadable";

	private LatteAnalysisCache $cache;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private DiscoveryResolver $discoveryResolver;

	/** @var list<string> */
	private array $firstPartyPaths;

	private ?ReflectionProvider $reflectionProvider;

	private ?AbsentClassLog $absentClassLog;

	/** @var list<string> */
	private array $templateLocators;

	private ?string $packageType;

	private ?ValueDependencyLog $valueDependencies;

	private ?PhpstanConfigSalt $configSalt;

	/** @var array<string, PhpRenderFacts> */
	private array $inProcessCache = [];

	/**
	 * The existence probes re-run this run, by kind and path: many cached classes share them.
	 *
	 * @var array<string, bool|string>
	 */
	private array $probedThisRun = [];

	private FileHashes $fileHashes;

	private ?FileRecords $fileRecords;

	private OpenQuestions $questions;

	/**
	 * @param list<string> $firstPartyPaths
	 * @param list<TemplateLocator> $templateLocators
	 */
	public function __construct(
		LatteAnalysisCache $cache,
		TemplateFactoryDefaultResolver $templateFactoryDefault,
		DiscoveryResolver $discoveryResolver,
		array $firstPartyPaths,
		?ReflectionProvider $reflectionProvider = null,
		?AbsentClassLog $absentClassLog = null,
		array $templateLocators = [],
		?PackageType $packageType = null,
		?ValueDependencyLog $valueDependencies = null,
		?PhpstanConfigSalt $configSalt = null,
		?FileHashes $fileHashes = null,
		?OpenQuestions $questions = null,
		?FileRecords $fileRecords = null
	)
	{
		$this->fileRecords = $fileRecords;
		$this->questions = $questions ?? new OpenQuestions();
		$this->fileHashes = $fileHashes ?? new FileHashes();
		$this->valueDependencies = $valueDependencies;
		$this->configSalt = $configSalt;
		$this->packageType = $packageType === null ? null : $packageType->get();
		$locators = [];
		foreach ($templateLocators as $locator) {
			$locators[] = get_class($locator);
		}

		sort($locators, SORT_STRING);
		$this->templateLocators = $locators;
		$this->reflectionProvider = $reflectionProvider;
		$this->absentClassLog = $absentClassLog;
		$this->cache = $cache;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->discoveryResolver = $discoveryResolver;
		$this->firstPartyPaths = (new FirstPartyPaths($firstPartyPaths))->normalized();
	}

	/**
	 * @param callable(): PhpRenderFacts $compute
	 */
	public function remember(string $className, callable $compute): PhpRenderFacts
	{
		$facts = $this->rememberUnlessDeferred($className, $compute);
		assert($facts !== null);

		return $facts;
	}

	/**
	 * @param callable(): (PhpRenderFacts|null) $compute null defers the facts to a later computation, nothing is kept
	 */
	public function rememberUnlessDeferred(string $className, callable $compute): ?PhpRenderFacts
	{
		return $this->questions->settling(fn (): array => $this->rememberOnce($className, $compute));
	}

	/**
	 * The facts of a class, not stored when a question was cut beneath their computation; computed with no question
	 * open, they are kept for the process.
	 *
	 * @param callable(): (PhpRenderFacts|null) $compute
	 * @return array{PhpRenderFacts|null, bool} the facts and whether a question was cut beneath them
	 */
	private function rememberOnce(string $className, callable $compute): array
	{
		$cached = $this->cached($className);
		if ($cached !== null) {
			return [$cached, false];
		}

		$nodeId = self::NAMESPACE_PREFIX . $className;
		if ($this->absentClassLog !== null) {
			$this->absentClassLog->begin();
		}

		if ($this->valueDependencies !== null) {
			$this->valueDependencies->begin();
		}

		$this->questions->enter("facts\0" . $className, false);
		$this->questions->computing('render facts');
		try {
			$facts = $compute();
		} finally {
			[$settled] = $this->questions->leave();
			$absentClasses = $this->absentClassLog !== null ? $this->absentClassLog->end() : [];
			$valueDependencies = $this->valueDependencies !== null ? $this->valueDependencies->end() : [];
		}

		if ($facts === null) {
			return [null, false];
		}

		if (!$settled) {
			return [$facts, true];
		}

		if (!$this->questions->lastStorable()) {
			if ($this->questions->isIdle()) {
				$this->inProcessCache[$className] = $facts;
			}

			return [$facts, false];
		}

		// An empty read set would validate a stored entry forever: such facts are computed every run.
		if ($facts->getReadSet() !== []) {
			$discovery = $facts->getDiscovery();
			$factsData = $facts->toArray();
			$this->cache->writeContentAddressed(self::ENVELOPE_HASH, $nodeId, [
				'formatVersion' => self::FORMAT_VERSION,
				'facts' => $factsData,
				'readSetHashes' => $this->recordsOf($facts->getReadSet(), new PositionedFiles($factsData)),
				'factoryDefault' => $this->templateFactoryDefault->resolve(),
				'mapping' => $this->discoveryResolver->resolveMapping(),
				'formulas' => $this->discoveryResolver->getFormulas(),
				'firstPartyPaths' => $this->firstPartyPaths,
				'templateLocators' => $this->templateLocators,
				'packageType' => $this->packageType,
				'existenceSet' => $discovery === null ? [] : $discovery->getExistenceSet(),
				'absentClasses' => $absentClasses,
				'valueDependencies' => $valueDependencies,
				'configSalt' => $this->configSalt === null ? null : $this->configSalt->get(),
			]);
		}

		return [$this->inProcessCache[$className] = $facts, false];
	}

	/**
	 * The facts this process holds or the store keeps fresh, without computing them.
	 */
	public function cached(string $className): ?PhpRenderFacts
	{
		if (array_key_exists($className, $this->inProcessCache)) {
			return $this->inProcessCache[$className];
		}

		$stored = $this->cache->readContentAddressed(self::ENVELOPE_HASH, self::NAMESPACE_PREFIX . $className);
		if ($stored === null || !$this->isFresh($stored)) {
			return null;
		}

		/** @var array<mixed> $factsData */
		$factsData = $stored['facts'];

		/** @var FactsArrayShape $factsData */
		return $this->inProcessCache[$className] = PhpRenderFacts::fromArray($factsData);
	}

	/**
	 * @param array<mixed> $stored
	 */
	private function isFresh(array $stored): bool
	{
		if (($stored['formatVersion'] ?? null) !== self::FORMAT_VERSION) {
			return false;
		}

		if (!isset($stored['facts']) || !is_array($stored['facts'])) {
			return false;
		}

		// The inputs no read-set file reflects, compared by value; array_key_exists() so a missing field never matches null.
		if (
			!array_key_exists('factoryDefault', $stored)
			|| $stored['factoryDefault'] !== $this->templateFactoryDefault->resolve()
		) {
			return false;
		}

		if (
			!array_key_exists('mapping', $stored)
			|| $stored['mapping'] !== $this->discoveryResolver->resolveMapping()
		) {
			return false;
		}

		if (($stored['templateLocators'] ?? null) !== $this->templateLocators) {
			return false;
		}

		// Whether an uncalled public method is a way to render follows the package type.
		if (!array_key_exists('packageType', $stored) || $stored['packageType'] !== $this->packageType) {
			return false;
		}

		if (
			!array_key_exists('formulas', $stored)
			|| $stored['formulas'] !== $this->discoveryResolver->getFormulas()
		) {
			return false;
		}

		if (
			!array_key_exists('firstPartyPaths', $stored)
			|| $stored['firstPartyPaths'] !== $this->firstPartyPaths
		) {
			return false;
		}

		// Each discovery probe is re-run with its kind's own function, so a directory replaced by a file changes it too.
		$existenceSet = $stored['existenceSet'] ?? null;
		if (!is_array($existenceSet)) {
			return false;
		}

		foreach ($existenceSet as $probe) {
			if (
				!is_array($probe)
				|| !is_string($probe['path'] ?? null)
				|| !self::isValidProbeResult($probe['kind'] ?? null, $probe['result'] ?? null)
			) {
				return false;
			}

			/** @var DiscoveryFact::PROBE_* $kind */
			$kind = $probe['kind'];
			if ($this->probeResult($kind, $probe['path']) !== $probe['result']) {
				return false;
			}
		}

		if (
			!array_key_exists('configSalt', $stored)
			|| $stored['configSalt'] !== ($this->configSalt === null ? null : $this->configSalt->get())
		) {
			return false;
		}

		if (
			$this->valueDependencies !== null
			&& !$this->valueDependencies->isCurrent($stored['valueDependencies'] ?? null)
		) {
			return false;
		}

		// A class the walk found absent may exist now.
		$absentClasses = $stored['absentClasses'] ?? null;
		if (!is_array($absentClasses)) {
			return false;
		}

		foreach ($absentClasses as $absentClass) {
			if (
				!is_string($absentClass)
				|| $this->reflectionProvider === null
				|| $this->reflectionProvider->hasClass($absentClass)
			) {
				return false;
			}
		}

		$records = $stored['readSetHashes'] ?? null;
		if (!is_array($records)) {
			return false;
		}

		foreach ($records as $file => $record) {
			if (!is_string($file) || !$this->isRecordCurrent($file, $record)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param mixed $kind
	 * @param mixed $result
	 */
	private static function isValidProbeResult($kind, $result): bool
	{
		if ($kind === DiscoveryFact::PROBE_LISTING || $kind === DiscoveryFact::PROBE_CONTENT) {
			return is_string($result);
		}

		return ($kind === DiscoveryFact::PROBE_DIR || $kind === DiscoveryFact::PROBE_FILE)
			&& is_bool($result);
	}

	/**
	 * @param DiscoveryFact::PROBE_* $kind
	 * @return bool|string
	 */
	private function probeResult(string $kind, string $path)
	{
		return $this->probedThisRun[$kind . "\0" . $path] ??= $this->probe($kind, $path);
	}

	/**
	 * @param DiscoveryFact::PROBE_* $kind
	 * @return bool|string
	 */
	private function probe(string $kind, string $path)
	{
		if ($kind === DiscoveryFact::PROBE_DIR) {
			return NamedPath::isDirectory($path);
		}

		if ($kind === DiscoveryFact::PROBE_CONTENT) {
			return $this->fileHashes->of($path);
		}

		return $kind === DiscoveryFact::PROBE_FILE
			? NamedPath::isFile($path)
			: TemplateDirectoryListing::digest($path);
	}

	/**
	 * @param mixed $record
	 */
	private function isRecordCurrent(string $file, $record): bool
	{
		return $this->fileRecords !== null
			? $this->fileRecords->isCurrent($file, $record)
			: $this->fileHashes->of($file) === $record;
	}

	/**
	 * @param list<string> $readSet
	 * @return array<string, string>
	 */
	private function recordsOf(array $readSet, PositionedFiles $positioned): array
	{
		// Facts of one file cost less than a digest of its code.
		$byContent = $this->fileRecords === null || count($readSet) === 1;
		$records = [];
		foreach ($readSet as $file) {
			$record = $byContent || $positioned->mayHold($file)
				? $this->fileHashes->of($file)
				: $this->fileRecords->ofCode($file);
			$records[$file] = $record === '' ? self::UNREADABLE_SENTINEL : $record;
		}

		return $records;
	}

}
