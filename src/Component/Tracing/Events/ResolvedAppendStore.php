<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PHPStan\Cache\Cache;
use PHPStan\Reflection\ReflectionProvider;
use function is_array;
use function is_string;
use function sha1;

// The resolved classes of each append kept in PHPStan's cache directory across runs, valid while every file they were
// resolved from has its recorded content and every class found absent still is: a warm validation hashes files and
// reflects and traces nothing; a changed file resolves again only the appends that read it. Salted by the code that
// resolves them and the configuration types depend on.
final class ResolvedAppendStore
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-event-append-classes-';

	private Cache $cache;

	private ReflectionProvider $reflectionProvider;

	private FileHashes $fileHashes;

	private ?PhpstanConfigSalt $configSalt;

	private OpenQuestions $questions;

	private ?string $identity = null;

	/** @var array<string, ResolvedAppend> */
	private array $resolved = [];

	public function __construct(
		Cache $cache,
		ReflectionProvider $reflectionProvider,
		?FileHashes $fileHashes = null,
		?PhpstanConfigSalt $configSalt = null,
		?OpenQuestions $questions = null
	)
	{
		$this->questions = $questions ?? new OpenQuestions();
		$this->cache = $cache;
		$this->reflectionProvider = $reflectionProvider;
		$this->fileHashes = $fileHashes ?? new FileHashes();
		$this->configSalt = $configSalt;
	}

	/**
	 * @param callable(): ResolvedAppend $resolve
	 */
	public function remember(string $key, callable $resolve): ResolvedAppend
	{
		return $this->questions->settling(fn (): array => $this->rememberOnce($key, $resolve));
	}

	// A resolution computed with a question cut beneath it is not stored; computed with no question open it is kept for
	// the process, as PhpFactsCache keeps facts.

	/**
	 * @param callable(): ResolvedAppend $resolve
	 * @return array{ResolvedAppend, bool}
	 */
	private function rememberOnce(string $key, callable $resolve): array
	{
		if (isset($this->resolved[$key])) {
			return [$this->resolved[$key], false];
		}

		$cacheKey = self::CACHE_KEY . sha1($key);
		$stored = $this->cache->load($cacheKey, $this->identity());
		$kept = is_array($stored) ? $this->fresh($stored) : null;
		if ($kept !== null) {
			return [$this->resolved[$key] = $kept, false];
		}

		$this->questions->enter("appends\0" . $key, false);
		$this->questions->computing('resolved append');
		try {
			$resolved = $resolve();
		} finally {
			[$settled] = $this->questions->leave();
		}

		if (!$settled) {
			return [$resolved, true];
		}

		if (!$this->questions->lastStorable()) {
			if ($this->questions->isIdle()) {
				$this->resolved[$key] = $resolved;
			}

			return [$resolved, false];
		}

		$hashes = [];
		foreach ($resolved->getDependencies() as $file) {
			$hashes[$file] = $this->fileHashes->of($file);
		}

		$this->cache->save($cacheKey, $this->identity(), [
			'resolved' => $resolved->toArray(),
			'hashes' => $hashes,
		]);

		return [$this->resolved[$key] = $resolved, false];
	}

	/**
	 * @param array<mixed> $stored
	 */
	private function fresh(array $stored): ?ResolvedAppend
	{
		if (!is_array($stored['resolved'] ?? null) || !is_array($stored['hashes'] ?? null)) {
			return null; // @codeCoverageIgnore a corrupted or foreign cache entry
		}

		foreach ($stored['hashes'] as $file => $hash) {
			if (!is_string($file) || !is_string($hash) || $this->fileHashes->of($file) !== $hash) {
				return null;
			}
		}

		$resolved = ResolvedAppend::fromArray($stored['resolved']);
		foreach ($resolved->getAbsent() as $className) {
			if ($this->reflectionProvider->hasClass($className)) {
				return null;
			}
		}

		return $resolved;
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION
			. '|' . ComponentTracingCodeVersion::get()
			. '|' . ($this->configSalt === null ? '' : $this->configSalt->get());
	}

}
