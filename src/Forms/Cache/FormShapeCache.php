<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Support\BoundedMap;
use OriPhpstan\Trace\Support\ComputedOnce;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use OriPhpstan\Trace\Support\StoreDirectory;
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
use const LOCK_NB;
use const LOCK_UN;

final class FormShapeCache
{

	public const CLAIM_ANSWER = 1;

	public const CLAIM_JOINED_ANSWER = 2;

	public const CLAIM_OUTSIDE_ADDS = 3;

	public const CLAIM_ANSWER_WITHOUT_OUTSIDE = 4;

	public const CLAIM_JOINED_WITHOUT_OUTSIDE = 5;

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

	private ?ComputedOnce $computedOnce;

	private DependencyRecorder $recorder;

	private BoundedMap $rememberCache;

	/** @var array<string, true> the entries of validated values this process stored */
	private array $stored = [];

	private int $claimedRank = 0;

	/**
	 * @param list<string> $analysedPaths
	 * @param list<string> $tracedFirstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		string $baseDirectory,
		?DependencyRecorder $recorder = null,
		?string $codeVersion = null,
		?CatalogIdentity $catalogIdentity = null,
		array $analysedPaths = [],
		array $tracedFirstPartyPaths = [],
		array $earlyTerminatingMethodCalls = [],
		string $bodyModels = '',
		string $includeResolvers = '',
		string $typerVersion = '',
		?PhpstanConfigSalt $configSalt = null,
		?ComputedOnce $computedOnce = null
	)
	{
		$this->recorder = $recorder ?? new DependencyRecorder();
		$this->baseDirectory = $baseDirectory;
		// A traced shape depends on what the trace counts as first party and on which calls end a request.
		$this->codeVersion = ($codeVersion ?? FormsCodeVersion::get($analysedPaths))
			. '-t' . substr(sha1(
				FormsCodeVersion::pathsDigest($tracedFirstPartyPaths) . serialize($earlyTerminatingMethodCalls),
			), 0, 16)
			. ($bodyModels === '' ? '' : '-m' . substr($bodyModels, 0, 16))
			. ($includeResolvers === '' ? '' : '-i' . substr($includeResolvers, 0, 16));
		$this->versionedDirectory = $baseDirectory . '/v' . $this->codeVersion;
		$this->catalogIdentity = $catalogIdentity;
		$this->typerVersion = $typerVersion;
		$this->configSalt = $configSalt;
		$this->computedOnce = $computedOnce;
		$this->rememberCache = new BoundedMap(self::REMEMBER_CACHE_LIMIT);
	}

	/**
	 * The store directory, resolved on first use: the reflection provider knows the analysed classes only once analysis runs.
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

		// Content-validated, so only directories of other analyser versions are dropped, once per process: the main process
		// may never open the store.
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

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function remember(string $fileContentHash, string $nodeId, callable $compute)
	{
		$key = sha1($fileContentHash . '|' . $nodeId);

		if ($this->rememberCache->has($key)) {
			/** @var array{v: mixed, d: array<string, string>, c?: list<string>} $cached */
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
	 * A value kept across runs and processes while every dependency it was computed from keeps its recorded state.
	 *
	 * @param callable(): array{0: mixed, 1: array<string, string>|null} $compute the value with its dependencies, or null dependencies for a value that may not be kept
	 * @param (callable(list<string>, array<string, string>): bool)|null $usable whether a kept value may be given here, by the cycle and the dependencies stored with it
	 * @param (callable(): bool)|null $claim takes the claim of a value none is kept of, true where a peer may have kept it meanwhile
	 * @return mixed
	 */
	public function rememberValidated(string $key, callable $compute, ?callable $usable = null, ?callable $claim = null)
	{
		$entryKey = sha1('validated|' . $key);
		do {
			$entry = $this->readEntry($entryKey);
			if ($entry !== null && ($usable === null || $usable($entry['c'] ?? [], $entry['d']))) {
				return $entry['v'];
			}

			$again = $entry === null && $claim !== null && $claim();
			$claim = null;
		} while ($again);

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
	 * @param list<string> $cycle the questions of the cycle the value answers one of
	 */
	public function storeValidated(string $key, $value, array $dependencies, array $cycle = []): void
	{
		$entryKey = sha1('validated|' . $key);
		if ($this->writeEntry($entryKey, $value, $dependencies, $cycle)) {
			$this->stored[$entryKey] = true;
		}
	}

	/**
	 * Claims the computing of a value, waiting where a peer computes it and the process may wait: the holder reads the
	 * store once more, computes and stores the value, and releases the claim.
	 *
	 * @param self::CLAIM_* $rank a process waits only for a rank above every one it holds, so no two wait for each other
	 * @return ComputationClaim|false|null false where a peer computes the value and $wait is false, null for a value every
	 *   process computes on its own
	 */
	public function claim(string $key, int $rank, bool $wait = true)
	{
		if ($rank <= $this->claimedRank || $this->isUnkept($key)) {
			return null;
		}

		$mayWait = $this->computedOnce === null || $this->computedOnce->mayWait();
		$lock = $this->acquireLock(sha1('claim|' . $key), $wait && $mayWait);
		if ($lock === false || $lock === null) {
			return $wait ? null : $lock;
		}

		$claim = new ComputationClaim($lock, $this->claimedRank);
		$this->claimedRank = $rank;
		if ($this->isUnkept($key)) {
			$this->release($claim);

			return null;
		}

		return $claim;
	}

	public function release(ComputationClaim $claim): void
	{
		$this->claimedRank = $claim->getOuterRank();
		$this->releaseLock($claim->getLock());
	}

	/**
	 * Notes that the value computed for the key cannot be kept: while the validation holds, no process waits for it.
	 *
	 * @param array<string, string> $validation
	 */
	public function markUnkept(string $key, array $validation): void
	{
		$this->writeEntry(sha1('unkept|' . $key), true, $validation);
	}

	/** Whether some process computed the value of the key and could not keep it. */
	public function isUnkept(string $key): bool
	{
		return $this->readEntry(sha1('unkept|' . $key)) !== null;
	}

	public function isKept(string $key): bool
	{
		$entryKey = sha1('validated|' . $key);

		return isset($this->stored[$entryKey]) || $this->readEntry($entryKey) !== null;
	}

	/**
	 * What the value stored under the key depends on, while it holds.
	 *
	 * @return array<string, string>|null null where none is stored
	 */
	public function validationOf(string $key): ?array
	{
		$entry = $this->readEntry(sha1('validated|' . $key));

		return $entry === null ? null : $entry['d'];
	}

	/**
	 * The value stored under the key while its validation holds.
	 *
	 * @return mixed null where there is none
	 */
	public function readValidated(string $key)
	{
		$entry = $this->readEntry(sha1('validated|' . $key));

		return $entry === null ? null : $entry['v'];
	}

	/**
	 * The RegistrationIndex's built map of mutation sites, content-addressed by a universe manifest hash; one process folds them
	 * under an exclusive lock, peers reaching the same manifest wait and load its result.
	 *
	 * @param callable(): array{m: array<string, list<array{file: string, fact: array<string, mixed>}>>, f: array<string, array<string, bool>>} $compute
	 * @return array{m: array<string, list<array{file: string, fact: array<string, mixed>}>>, f: array<string, array<string, bool>>}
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
			// Re-read under the lock: a peer may have folded and written the entry in the meantime.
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
	 * @return array{m: array<string, list<array{file: string, fact: array<string, mixed>}>>, f: array<string, array<string, bool>>}|null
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
			|| !isset($entry['m'])
			|| !is_array($entry['m'])
			|| !isset($entry['f'])
			|| !is_array($entry['f'])
		) {
			return null;
		}

		/** @var array{m: array<string, list<array{file: string, fact: array<string, mixed>}>>, f: array<string, array<string, bool>>} $entry */
		return $entry;
	}

	public function clear(): void
	{
		$this->stored = [];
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

			return [$value, $this->recorder->endFrame()];
		} catch (Throwable $e) {
			$this->recorder->endFrame();

			throw $e;
		}
	}

	/**
	 * @return array{v: mixed, d: array<string, string>, c?: list<string>}|null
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

		/** @var array{v: mixed, d: array<string, string>, c?: list<string>} $entry */
		if (!$this->recorder->stillValid($entry['d'])) {
			return null;
		}

		return $entry;
	}

	/**
	 * @param mixed $value
	 * @param array<string, string> $dependencies
	 * @param list<string> $cycle the questions of the cycle the value answers one of
	 * @return bool whether it is written
	 */
	private function writeEntry(string $key, $value, array $dependencies, array $cycle = []): bool
	{
		try {
			$serialized = serialize(
				['v' => $value, 'd' => $dependencies] + ($cycle === [] ? [] : ['c' => $cycle]),
			);
		} catch (Throwable $e) {
			return false;
		}

		return $this->writeAtomic($key, $serialized);
	}

	/**
	 * @return ($wait is true ? resource|null : resource|false|null) null where no lock file can be opened, false where a
	 *   peer holds it
	 */
	private function acquireLock(string $key, bool $wait = true)
	{
		if (!StoreDirectory::create($this->directory())) {
			return null;
		}

		$handle = @fopen($this->directory() . '/' . $key . '.lock', 'c');
		if ($handle === false) {
			return null;
		}

		if (!@flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB, $busy) && $busy === 1) {
			fclose($handle);

			return false;
		}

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

	private function writeAtomic(string $key, string $serialized): bool
	{
		if (!StoreDirectory::create($this->directory())) {
			return false;
		}

		$path = $this->directory() . '/' . $key . '.ser';
		$tmp = $this->directory() . '/' . $key . '.' . getmypid() . '.' . uniqid('', true) . '.tmp';

		try {
			FileSystem::write($tmp, $serialized);
		} catch (Throwable $e) {
			return false;
		}

		// rename() replaces an entry another process wrote at once; FileSystem::rename() deletes it first and loses the race.
		if (!@rename($tmp, $path)) {
			@unlink($tmp);

			return false;
		}

		return true;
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
			return; // @codeCoverageIgnore glob() fails only on a filesystem error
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
			return; // @codeCoverageIgnore a sibling process pruned the directory after glob() listed it
		}

		try {
			FileSystem::delete($directory);
		} catch (Throwable $e) {
			// best-effort; concurrent pruning by a sibling is harmless
		}
	}

}
