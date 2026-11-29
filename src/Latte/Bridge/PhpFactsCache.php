<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\TemplateDirectoryListing;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use OriPhpstan\Nette\Support\FileHashes;
use OriPhpstan\Nette\Support\PackageType;
use OriPhpstan\Nette\Support\PhpstanConfigSalt;
use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use PHPStan\Reflection\ReflectionProvider;
use function array_key_exists;
use function assert;
use function get_class;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_string;
use function sha1_file;
use function sort;
use const SORT_STRING;

/**
 * @phpstan-import-type FactsArrayShape from PhpRenderFacts
 */
final class PhpFactsCache
{

	// Bumped on every facts-shape change; isFresh() requires an exact match, so envelopes written
	// by any other shape (including pre-versioned ones missing the field) read stale. Version 3:
	// walk semantics gained the convention channel - a version-2 envelope over unchanged files
	// would rehash fresh forever while serving convention-less candidates. Version 4: the NEW
	// channel gained the resolvedness guard - a version-3 envelope would keep serving class-level
	// candidates seeded by dead overridden-ancestor createTemplate() bodies. Version 5: facts
	// gained the views/mutations/open-view-set domain - a version-4 envelope lacks the keys
	// fromArray() now requires. Version 6: public non-dispatch helpers reachable in-class only
	// from shutdown degraded from EFFECTIVE_NO to MAYBE - a version-5 envelope would keep serving
	// their excluded-view facts. Version 7: facts gained the discovery domain and the envelope its
	// two invalidation inputs (resolved mapping value + re-probed existence-set) - a version-6
	// envelope lacks the discovery key and its probes would never be re-validated. Version 8: the
	// existence-set became kind-tagged (dir probes re-validated with is_dir, file probes with
	// is_file) and the envelope gained the resolved formulas-assignment value - a version-7
	// envelope's flat existence-set misses dir/file swaps and its missing formulas field would
	// keep serving discovery computed under a superseded assignment map. Version 9: the view axis
	// gained the formulas' reverse operation (a template file with no dispatch method is a view),
	// so discovery carries file-derived views and the existence-set a third probe kind whose
	// result is a directory-listing digest - a version-8 envelope has neither. Version 10: facts
	// gained createTemplate()'s resolved control argument - a version-9 envelope lacks the key
	// fromArray() now requires. Version 11: the envelope gained the normalised first-party paths the
	// walk's app-root gate reads - a version-10 envelope would keep serving facts computed under a
	// superseded orisai.nette.latte.firstPartyPaths value. Version 12: a convention method whose body is a
	// static `return <path>;` resolves without a formula - a version-11 envelope over unchanged files
	// would keep serving the opaque hole. Version 13: the envelope gained the class names the walk
	// found absent - a version-12 envelope would keep serving facts computed before such a class appeared.
	// Version 14: facts gained the filters registered on the template - a version-13 envelope lacks the
	// keys fromArray() now requires. Version 15: the functions registered on it, and the sites opening
	// either set. Version 16: an opening site names its registering method. Version 17: the renders of the class's
	// templates, path by path.
	public const FORMAT_VERSION = 69;

	private const NAMESPACE_PREFIX = 'phpfacts|';

	// The read-set isn't known until $compute() has run once, so the entry is stored under a
	// plain class-name key and self-validated by rehashing its own recorded read-set at load
	// time - rememberByManifest()/rememberContentAddressed() both require the manifest/hash
	// upfront, which this call site cannot supply.
	private const ENVELOPE_HASH = 'envelope';

	// sha1_file() failing at write time (unreadable/vanished member) is stored under this sentinel
	// instead of the file's own content: no real sha1_file() result can ever equal it, so isFresh()
	// treats the entry as perpetually stale until a successful write records a real hash.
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

	// Existence probes repeat heavily across cached classes (shared templates/ dirs), so the
	// per-load re-probe batches through one memoized stat per (kind, path) per run.
	/** @var array<string, bool|string> */
	private array $probedThisRun = [];

	private FileHashes $fileHashes;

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
		?OpenQuestions $questions = null
	)
	{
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

	// A computation returning null defers the facts to a later one: nothing is kept of it.

	/**
	 * @param callable(): (PhpRenderFacts|null) $compute
	 */
	public function rememberUnlessDeferred(string $className, callable $compute): ?PhpRenderFacts
	{
		return $this->questions->settling(fn (): array => $this->rememberOnce($className, $compute));
	}

	// Facts computed with a question cut beneath them are not stored; computed with no question open they are kept for the
	// process, since every asker with no question open has them computed with the same cuts (those of settled answers).

	/**
	 * @param callable(): (PhpRenderFacts|null) $compute
	 * @return array{PhpRenderFacts|null, bool}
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
		try {
			$facts = $compute();
		} finally {
			[$settled, $consulted] = $this->questions->leave();
			$absentClasses = $this->absentClassLog !== null ? $this->absentClassLog->end() : [];
			$valueDependencies = $this->valueDependencies !== null ? $this->valueDependencies->end() : [];
		}

		if ($facts === null) {
			return [null, false];
		}

		if (!$settled) {
			return [$facts, true];
		}

		if ($this->questions->lastCut() !== [] || in_array(true, $consulted, true)) {
			if ($this->questions->isIdle()) {
				$this->inProcessCache[$className] = $facts;
			}

			return [$facts, false];
		}

		// An empty read-set (unresolvable/fileless class) has nothing to rehash, so a persisted
		// entry would validate vacuously forever - compute every run instead.
		if ($facts->getReadSet() !== []) {
			$discovery = $facts->getDiscovery();
			$this->cache->writeContentAddressed(self::ENVELOPE_HASH, $nodeId, [
				'formatVersion' => self::FORMAT_VERSION,
				'facts' => $facts->toArray(),
				'readSetHashes' => self::hashReadSet($facts->getReadSet()),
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

	// The facts this process holds or the store keeps fresh, without computing them.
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

		// The factory-default rung reads the live DI container, which no read-set file reflects -
		// the RESOLVED value is compared instead. array_key_exists (not ??) so envelopes predating
		// the field can never validate against a currently-null default.
		if (
			!array_key_exists('factoryDefault', $stored)
			|| $stored['factoryDefault'] !== $this->templateFactoryDefault->resolve()
		) {
			return false;
		}

		// Same live-container discipline for the presenter mapping discovery derives names from.
		if (
			!array_key_exists('mapping', $stored)
			|| $stored['mapping'] !== $this->discoveryResolver->resolveMapping()
		) {
			return false;
		}

		if (($stored['templateLocators'] ?? null) !== $this->templateLocators) {
			return false;
		}

		// Whether an uncalled public method is a way to render follows the package type, which no read-set file reflects.
		if (!array_key_exists('packageType', $stored) || $stored['packageType'] !== $this->packageType) {
			return false;
		}

		// Same live-config discipline for the formula-assignment map discovery derives candidates
		// from - a config-only assignment change reflects in no read-set file.
		if (
			!array_key_exists('formulas', $stored)
			|| $stored['formulas'] !== $this->discoveryResolver->getFormulas()
		) {
			return false;
		}

		// Same live-config discipline for the first-party boundary the walk's app-root gate reads:
		// whether a class qualifies at all, and which ancestors and callees it may follow, depend on
		// orisai.nette.latte.firstPartyPaths, which no read-set file reflects.
		if (
			!array_key_exists('firstPartyPaths', $stored)
			|| $stored['firstPartyPaths'] !== $this->firstPartyPaths
		) {
			return false;
		}

		// Discovery candidates depend on which probed paths existed at compute time - files no
		// read-set hash reflects (most never exist) - and on the CONTENTS of the directories the
		// formulas' reverse operation enumerates, which no stat reflects at all. Each probe is
		// re-validated with its recorded kind's own function (is_dir/is_file/listing digest), so a
		// dir replaced by a same-named file - or a template appearing in an enumerated directory -
		// changes the result. Any change invalidates the envelope.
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

		// The configuration the scope types template values under, and the values extensions declared while typing
		// them, reflect in no read-set file either.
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

		// The walk's answer that a class does not exist reflects in no read-set file either.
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

		$readSetHashes = $stored['readSetHashes'] ?? null;
		if (!is_array($readSetHashes)) {
			return false;
		}

		foreach ($readSetHashes as $file => $hash) {
			if (!is_string($file) || !is_string($hash) || $this->fileHashes->of($file) !== $hash) {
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
		return $this->probedThisRun[$kind . "\0" . $path] ??= self::probe($kind, $path);
	}

	/**
	 * @param DiscoveryFact::PROBE_* $kind
	 * @return bool|string
	 */
	private static function probe(string $kind, string $path)
	{
		if ($kind === DiscoveryFact::PROBE_DIR) {
			return is_dir($path);
		}

		if ($kind === DiscoveryFact::PROBE_CONTENT) {
			return is_file($path) ? (string) sha1_file($path) : '';
		}

		return $kind === DiscoveryFact::PROBE_FILE
			? is_file($path)
			: TemplateDirectoryListing::digest($path);
	}

	/**
	 * @param list<string> $readSet
	 * @return array<string, string>
	 */
	private static function hashReadSet(array $readSet): array
	{
		$hashes = [];
		foreach ($readSet as $file) {
			$hash = is_file($file) ? sha1_file($file) : false;
			$hashes[$file] = $hash === false ? self::UNREADABLE_SENTINEL : $hash;
		}

		return $hashes;
	}

}
