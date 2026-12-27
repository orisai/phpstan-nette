<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Trace\Support\AbsentSymbols;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PHPStan\Cache\Cache;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function is_array;
use function is_string;
use function sha1;

/**
 * The resolved classes of each append kept in PHPStan's cache directory across runs, valid while the files they were
 * resolved from and the classes found absent are unchanged; a changed file resolves again only the appends reading it.
 */
final class ResolvedAppendStore
{

	public const FORMAT_VERSION = 2;

	private const CACHE_KEY = 'orisai-nette-event-append-classes-';

	private Cache $cache;

	private ReflectionProvider $reflectionProvider;

	private FileHashes $fileHashes;

	private ?PhpstanConfigSalt $configSalt;

	private OpenQuestions $questions;

	private ?AbsentSymbols $absentSymbols;

	private ?string $identity = null;

	/** @var array<string, ResolvedAppend> */
	private array $resolved = [];

	public function __construct(
		Cache $cache,
		ReflectionProvider $reflectionProvider,
		?FileHashes $fileHashes = null,
		?PhpstanConfigSalt $configSalt = null,
		?OpenQuestions $questions = null,
		?AbsentSymbols $absentSymbols = null
	)
	{
		$this->absentSymbols = $absentSymbols;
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

	/**
	 * A resolution computed with a question cut beneath it is not stored; computed with no question open it is kept for
	 * the process.
	 *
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
			'absent' => $this->absentSymbols === null
				? []
				: array_keys($this->absentSymbols->namedIn($resolved->getDependencies())),
		]);

		return [$this->resolved[$key] = $resolved, false];
	}

	/**
	 * @param array<mixed> $stored
	 */
	private function fresh(array $stored): ?ResolvedAppend
	{
		if (
			!is_array($stored['resolved'] ?? null)
			|| !is_array($stored['hashes'] ?? null)
			|| !is_array($stored['absent'] ?? null)
		) {
			return null; // @codeCoverageIgnore a corrupted or foreign cache entry
		}

		foreach ($stored['hashes'] as $file => $hash) {
			if (!is_string($file) || !is_string($hash) || $this->fileHashes->of($file) !== $hash) {
				return null;
			}
		}

		foreach ($stored['absent'] as $symbol) {
			if (!is_string($symbol) || $this->absentSymbols === null || $this->absentSymbols->isPresent($symbol)) {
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
