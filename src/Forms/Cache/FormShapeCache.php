<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use Nette\Forms\Container as NetteContainer;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Support\BoundedMap;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use PHPStan\Analyser\DependencyTracker;
use Throwable;
use function array_key_exists;
use function fclose;
use function flock;
use function fopen;
use function getmypid;
use function glob;
use function is_array;
use function is_dir;
use function is_file;
use function rename;
use function serialize;
use function sha1;
use function substr;
use function uniqid;
use function unlink;
use function unserialize;
use const GLOB_ONLYDIR;
use const LOCK_EX;
use const LOCK_UN;

final class FormShapeCache
{

	private const REMEMBER_CACHE_LIMIT = 2048;

	/** @var array<string, true> */
	private static array $prunedBaseDirectories = [];

	private string $baseDirectory;

	private string $versionedDirectory;

	private string $codeVersion;

	private ?string $directory = null;

	private ?CatalogIdentity $catalogIdentity;

	private string $typerVersion;

	private ?PhpstanConfigSalt $configSalt;

	private DependencyRecorder $recorder;

	private ?ShapeDependencyCollector $shapeDependencies;

	private string $defaultContainerClass;

	private BoundedMap $rememberCache;

	/**
	 * @param list<string> $analysedPaths
	 * @param list<string> $tracedFirstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		string $baseDirectory,
		?DependencyRecorder $recorder = null,
		?ShapeDependencyCollector $shapeDependencies = null,
		?string $codeVersion = null,
		?string $defaultContainerClass = null,
		?CatalogIdentity $catalogIdentity = null,
		array $analysedPaths = [],
		array $tracedFirstPartyPaths = [],
		array $earlyTerminatingMethodCalls = [],
		string $bodyModels = '',
		string $includeResolvers = '',
		string $typerVersion = '',
		?PhpstanConfigSalt $configSalt = null
	)
	{
		// The wiring supplies recorder + shapeDependencies; codeVersion defaults to the real
		// analyser version. All are optional only for direct-construction tests.
		$this->recorder = $recorder ?? new DependencyRecorder();
		$this->shapeDependencies = $shapeDependencies;
		// The class a custom container/replicator falls back to when its concrete type can't be
		// resolved from the call site. Configured per analysed application via wiring; the Nette
		// base is only the inert default for direct-construction tests.
		$this->defaultContainerClass = $defaultContainerClass ?? NetteContainer::class;
		$this->baseDirectory = $baseDirectory;
		// A traced shape depends on what the trace counts as first party and on which calls end a request.
		$this->codeVersion = ($codeVersion ?? FormsCodeVersion::get($this->defaultContainerClass, $analysedPaths))
			. '-t' . substr(sha1(
				FormsCodeVersion::pathsDigest($tracedFirstPartyPaths) . serialize($earlyTerminatingMethodCalls),
			), 0, 16)
			. ($bodyModels === '' ? '' : '-m' . substr($bodyModels, 0, 16))
			. ($includeResolvers === '' ? '' : '-i' . substr($includeResolvers, 0, 16));
		$this->versionedDirectory = $baseDirectory . '/v' . $this->codeVersion;
		$this->catalogIdentity = $catalogIdentity;
		$this->typerVersion = $typerVersion;
		$this->configSalt = $configSalt;
		$this->rememberCache = new BoundedMap(self::REMEMBER_CACHE_LIMIT);
	}

	/**
	 * User catalogs are read through the reflection provider, which knows the analysed classes only
	 * once analysis runs - so the directory is resolved on first use, not at container build.
	 */
	private function directory(): string
	{
		if ($this->directory !== null) {
			return $this->directory;
		}

		$catalogs = $this->catalogIdentity !== null ? $this->catalogIdentity->get() : '';
		$directory = $catalogs === '' ? $this->versionedDirectory : $this->versionedDirectory . '-' . $catalogs;
		// The traced answers hold values PHPStan's scope typed: the typer's code and the analyser's configuration.
		if ($this->typerVersion !== '' || $this->configSalt !== null) {
			$directory .= '-s' . substr(sha1(
				$this->typerVersion . "\0" . ($this->configSalt === null ? '' : $this->configSalt->get()),
			), 0, 16);
		}

		// Content-validated, so no clearing — only drop directories of other analyser versions, once
		// per process. Every process of a run shares this run's directory, and the main process may
		// never open the store at all now that a run answered from the result cache needs no salt.
		if (!isset(self::$prunedBaseDirectories[$this->baseDirectory])) {
			self::$prunedBaseDirectories[$this->baseDirectory] = true;
			self::pruneOtherVersions($this->baseDirectory, $directory);
		}

		return $this->directory = $directory;
	}

	public function recorder(): DependencyRecorder
	{
		return $this->recorder;
	}

	public function defaultContainerClass(): string
	{
		return $this->defaultContainerClass;
	}

	public function codeVersion(): string
	{
		return $this->codeVersion;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function trackDependencies(DependencyTracker $tracker, callable $compute)
	{
		return $this->recorder->track($tracker, $compute);
	}

	public function recordShapeDependencies(FormShape $shape): void
	{
		if ($this->shapeDependencies !== null) {
			$this->shapeDependencies->record($shape);
		}
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function remember(string $fileContentHash, string $nodeId, callable $compute)
	{
		$key = sha1($fileContentHash . '|' . $nodeId);

		if ($this->rememberCache->has($key)) {
			/** @var array{v: mixed, d: array<string, string>} $cached */
			$cached = $this->rememberCache->get($key);
			$this->recorder->replay($cached['d']);

			return $cached['v'];
		}

		$entry = $this->readEntry($key);
		if ($entry !== null) {
			$this->recorder->replay($entry['d']);
			$this->rememberCache->set($key, $entry);

			return $entry['v'];
		}

		[$value, $deps] = $this->computeShapeWithDependencies($compute);
		$this->writeEntry($key, $value, $deps);
		$this->rememberCache->set($key, ['v' => $value, 'd' => $deps]);

		return $value;
	}

	/**
	 * A value kept across runs and processes while every dependency it was computed from has its recorded state: a pure
	 * function of the key and the dependencies, so whichever process computes it first, the others read the same value.
	 * The computation returns the value with its dependencies, or null dependencies for a value that may not be kept (one
	 * computed with a cycle cut short, which depends on what asked first). Nothing is replayed: the value carries what
	 * its readers depend on.
	 *
	 * @param callable(): array{0: mixed, 1: array<string, string>|null} $compute
	 * @return mixed
	 */
	public function rememberValidated(string $key, callable $compute)
	{
		$entryKey = sha1('validated|' . $key);
		$entry = $this->readEntry($entryKey);
		if ($entry !== null) {
			return $entry['v'];
		}

		[$value, $dependencies] = $compute();
		if ($dependencies !== null) {
			$this->writeEntry($entryKey, $value, $dependencies);
		}

		return $value;
	}

	/**
	 * A value rememberValidated() computed but did not store, stored once its validation is known.
	 *
	 * @param mixed $value
	 * @param array<string, string> $dependencies
	 */
	public function storeValidated(string $key, $value, array $dependencies): void
	{
		$this->writeEntry(sha1('validated|' . $key), $value, $dependencies);
	}

	/**
	 * The RegistrationIndex's built reverse maps, content-addressed by a universe manifest hash (the
	 * sorted file => content-hash set the fold reduces). A hit is unconditionally valid: the manifest
	 * captures every universe file's content and this versioned directory captures the extraction code,
	 * so no per-dependency validation applies. One process folds and writes under an exclusive lock;
	 * peers reaching the same manifest while it folds block, then load its result — the whole-universe
	 * fold runs once per manifest per run instead of once per demanding worker.
	 *
	 * @param callable(): array{h: array<string, list<array{file: string, fact: array<string, mixed>}>>, p: array<string, list<array{file: string, fact: array<string, mixed>}>>, m: array<string, list<array{file: string, fact: array<string, mixed>}>>} $compute
	 * @return array{h: array<string, list<array{file: string, fact: array<string, mixed>}>>, p: array<string, list<array{file: string, fact: array<string, mixed>}>>, m: array<string, list<array{file: string, fact: array<string, mixed>}>>}
	 */
	public function rememberRegistrationIndex(string $manifest, callable $compute): array
	{
		$key = sha1('regidx|' . $manifest);

		$loaded = $this->readRegistrationIndexEntry($key);
		if ($loaded !== null) {
			return $loaded;
		}

		$lock = $this->acquireLock($key);
		try {
			// Re-read under the lock: a peer may have folded and written the entry while we waited.
			$loaded = $this->readRegistrationIndexEntry($key);
			if ($loaded !== null) {
				return $loaded;
			}

			$value = $compute();
			$this->writeAtomic($key, serialize($value));

			return $value;
		} finally {
			$this->releaseLock($lock);
		}
	}

	/**
	 * @return array{h: array<string, list<array{file: string, fact: array<string, mixed>}>>, p: array<string, list<array{file: string, fact: array<string, mixed>}>>, m: array<string, list<array{file: string, fact: array<string, mixed>}>>}|null
	 */
	private function readRegistrationIndexEntry(string $key): ?array
	{
		$cached = self::readFile($this->directory() . '/' . $key . '.ser');
		if ($cached === null) {
			return null;
		}

		$entry = unserialize($cached);
		if (
			!is_array($entry)
			|| !isset($entry['h'], $entry['p'], $entry['m'])
			|| !is_array($entry['h'])
			|| !is_array($entry['p'])
			|| !is_array($entry['m'])
		) {
			return null;
		}

		/** @var array{h: array<string, list<array{file: string, fact: array<string, mixed>}>>, p: array<string, list<array{file: string, fact: array<string, mixed>}>>, m: array<string, list<array{file: string, fact: array<string, mixed>}>>} $entry */
		return $entry;
	}

	public function clear(): void
	{
		$this->rememberCache->clear();
		self::deleteDirectory($this->directory());
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return array{0: T, 1: array<string, string>}
	 */
	public function computeShapeWithDependencies(callable $compute): array
	{
		$this->recorder->beginFrame();

		try {
			$value = $compute();
			if ($value instanceof FormShape) {
				$this->recordShapeDependencies($value);
			}

			return [$value, $this->recorder->endFrame()];
		} catch (Throwable $e) {
			$this->recorder->endFrame();

			throw $e;
		}
	}

	/**
	 * @return array{v: mixed, d: array<string, string>}|null
	 */
	private function readEntry(string $key): ?array
	{
		$cached = self::readFile($this->directory() . '/' . $key . '.ser');
		if ($cached === null) {
			return null;
		}

		$entry = unserialize($cached);
		if (
			!is_array($entry)
			|| !array_key_exists('v', $entry)
			|| !isset($entry['d'])
			|| !is_array($entry['d'])
		) {
			return null;
		}

		/** @var array{v: mixed, d: array<string, string>} $entry */
		if (!$this->recorder->stillValid($entry['d'])) {
			return null;
		}

		return $entry;
	}

	/**
	 * @param mixed $value
	 * @param array<string, string> $dependencies
	 */
	private function writeEntry(string $key, $value, array $dependencies): void
	{
		try {
			$serialized = serialize(['v' => $value, 'd' => $dependencies]);
		} catch (Throwable $e) {
			return;
		}

		$this->writeAtomic($key, $serialized);
	}

	/**
	 * @return resource|null
	 */
	private function acquireLock(string $key)
	{
		try {
			FileSystem::createDir($this->directory());
		} catch (Throwable $e) {
			return null;
		}

		$handle = @fopen($this->directory() . '/' . $key . '.lock', 'c');
		if ($handle === false) {
			return null;
		}

		@flock($handle, LOCK_EX);

		return $handle;
	}

	/**
	 * @param resource|null $handle
	 */
	private function releaseLock($handle): void
	{
		if ($handle === null) {
			return;
		}

		@flock($handle, LOCK_UN);
		@fclose($handle);
	}

	private function writeAtomic(string $key, string $serialized): void
	{
		$path = $this->directory() . '/' . $key . '.ser';
		$tmp = $this->directory() . '/' . $key . '.' . getmypid() . '.' . uniqid('', true) . '.tmp';

		try {
			FileSystem::write($tmp, $serialized);
		} catch (Throwable $e) {
			return;
		}

		// rename() replaces an entry another process wrote at once; FileSystem::rename() deletes it first and loses the race.
		if (!@rename($tmp, $path)) {
			@unlink($tmp);
		}
	}

	private static function readFile(string $path): ?string
	{
		if (!is_file($path)) {
			return null;
		}

		try {
			return FileSystem::read($path);
		} catch (Throwable $e) {
			return null;
		}
	}

	private static function pruneOtherVersions(string $baseDirectory, string $current): void
	{
		if (!is_dir($baseDirectory)) {
			return;
		}

		$matches = glob($baseDirectory . '/v*', GLOB_ONLYDIR);
		if ($matches === false) {
			return;
		}

		foreach ($matches as $directory) {
			if ($directory !== $current) {
				self::deleteDirectory($directory);
			}
		}
	}

	private static function deleteDirectory(string $directory): void
	{
		if (!is_dir($directory)) {
			return;
		}

		try {
			FileSystem::delete($directory);
		} catch (Throwable $e) {
			// best-effort; concurrent pruning by a sibling is harmless
		}
	}

}
