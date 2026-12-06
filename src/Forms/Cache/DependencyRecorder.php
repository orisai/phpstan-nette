<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function explode;
use function is_file;
use function ltrim;
use function sha1_file;
use function strlen;
use function strncmp;
use function substr;

final class DependencyRecorder
{

	// A dependency key opening with this NUL-led sentinel is a contributor fingerprint, not a file path
	// (no filesystem path contains a NUL byte); the ipKey follows it. stillValid routes such a key to
	// the fingerprint validator instead of hashing it as a file.
	private const FINGERPRINT_PREFIX = "\0fingerprint\x1f";

	private const ABSENT_CLASS_PREFIX = "\0absentClass\x1f";

	// A value a ResultCacheValueExtension answers (the class hierarchy's, Hierarchy\Finality::dependency()): the
	// extension class and the key follow it, the value recorded is the one the computation saw.
	private const VALUE_PREFIX = "\0value\x1f";

	/** @var list<array<string, string>> */
	private array $frames = [];

	/** @var array<string, string|null> */
	private array $hashes = [];

	private ?FingerprintValidator $fingerprintValidator = null;

	private ?ReflectionProvider $reflectionProvider;

	private ?ValueDependencyCollector $values;

	/** @var array<string, string|null> */
	private array $currentValues = [];

	public function __construct(
		?ReflectionProvider $reflectionProvider = null,
		?ValueDependencyCollector $values = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->values = $values;
	}

	public function setFingerprintValidator(FingerprintValidator $fingerprintValidator): void
	{
		$this->fingerprintValidator = $fingerprintValidator;
	}

	public static function fingerprintIpKey(string $dependencyKey): ?string
	{
		if (strncmp($dependencyKey, self::FINGERPRINT_PREFIX, strlen(self::FINGERPRINT_PREFIX)) !== 0) {
			return null;
		}

		return (string) substr($dependencyKey, strlen(self::FINGERPRINT_PREFIX));
	}

	// A memo serving the value must replay these on every later read: a reader in another file depends
	// on what the first computation read.

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return array{0: T, 1: array<string, string>}
	 */
	public function capture(callable $compute): array
	{
		$this->beginFrame();

		try {
			$value = $compute();
		} catch (Throwable $e) {
			$this->endFrame();

			throw $e;
		}

		return [$value, $this->endFrame()];
	}

	public function beginFrame(): void
	{
		$this->frames[] = [];
	}

	public function hasActiveFrame(): bool
	{
		return $this->frames !== [];
	}

	/**
	 * Detach the whole frame stack so a nested computation records into a clean slate — its reads
	 * cannot reach the enclosing frames. The returned handle restores them via restoreFrames().
	 *
	 * @return list<array<string, string>>
	 */
	public function detachFrames(): array
	{
		$saved = $this->frames;
		$this->frames = [];

		return $saved;
	}

	/**
	 * @param list<array<string, string>> $saved
	 */
	public function restoreFrames(array $saved): void
	{
		$this->frames = $saved;
	}

	public function record(string $file): void
	{
		if ($this->frames === []) {
			return;
		}

		$hash = $this->hash($file);
		if ($hash === null) {
			return;
		}

		// All active frames, not just the innermost: a nested read is a dependency of every
		// enclosing shape too.
		foreach ($this->frames as $index => $_) {
			$this->frames[$index][$file] = $hash;
		}
	}

	public static function absentClassDependencyKey(string $className): string
	{
		return self::ABSENT_CLASS_PREFIX . ltrim($className, '\\');
	}

	public function recordAbsentClass(string $className): void
	{
		if ($this->frames === []) {
			return;
		}

		$key = self::absentClassDependencyKey($className);
		foreach ($this->frames as $index => $_) {
			$this->frames[$index][$key] = '';
		}
	}

	public function recordValue(string $extension, string $key): void
	{
		if ($this->frames === []) {
			return;
		}

		$dependency = self::VALUE_PREFIX . $extension . "\x1f" . $key;
		$value = $this->currentValue($dependency) ?? '';
		foreach ($this->frames as $index => $_) {
			$this->frames[$index][$dependency] = $value;
		}
	}

	/**
	 * Record a key's contributor fingerprint into every active frame. An entry answered inside a frame
	 * EMBEDS that answer, whose correctness depends on the key's contributor set (which sites register
	 * for it) — a set no per-file dependency captures, since a registration in a file created after the
	 * entry was written never appears among the recorded files. On the next run stillValid refolds the
	 * universe and re-derives the fingerprint; a moved set invalidates the entry.
	 */
	public function recordFingerprint(string $ipKey, string $fingerprint): void
	{
		if ($this->frames === []) {
			return;
		}

		$key = self::FINGERPRINT_PREFIX . $ipKey;
		foreach ($this->frames as $index => $_) {
			$this->frames[$index][$key] = $fingerprint;
		}
	}

	// The bridge between the store's records and PHPStan's result cache: whatever the computation
	// read becomes a dependency of the analysed file.

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function track(DependencyTracker $tracker, callable $compute)
	{
		[$value, $dependencies] = $this->capture($compute);

		foreach (array_keys($dependencies) as $key) {
			$absentClass = self::absentClassName($key);
			if ($absentClass !== null) {
				$tracker->trackClassDependency($absentClass);

				continue;
			}

			$valueDependency = self::valueDependency($key);
			if ($valueDependency !== null) {
				// @phpstan-ignore argument.type (a class-string recorded by recordValue())
				$tracker->trackValueDependency($valueDependency[0], $valueDependency[1]);

				continue;
			}

			$ipKey = self::fingerprintIpKey($key);
			$tracker->trackValueDependency(
				FormsValueExtension::class,
				$ipKey === null ? FormsValueExtension::sourceKey($key) : FormsValueExtension::contributorsKey($ipKey),
			);
		}

		return $value;
	}

	/**
	 * @return array<string, string>
	 */
	public function endFrame(): array
	{
		$frame = array_pop($this->frames);

		return $frame ?? [];
	}

	/**
	 * @param array<string, string> $dependencies
	 */
	public function replay(array $dependencies): void
	{
		if ($this->frames === []) {
			return;
		}

		foreach ($dependencies as $file => $hash) {
			foreach ($this->frames as $index => $_) {
				$this->frames[$index][$file] = $hash;
			}
		}
	}

	/**
	 * @param array<string, string> $dependencies
	 */
	public function stillValid(array $dependencies): bool
	{
		foreach ($dependencies as $file => $hash) {
			if (strncmp($file, self::FINGERPRINT_PREFIX, strlen(self::FINGERPRINT_PREFIX)) === 0) {
				// A contributor fingerprint: refold the universe and compare. A null current
				// fingerprint (universe unenumerable) or a missing validator leaves the set
				// unverifiable, so the embedding entry is treated as invalid (recompute) — sound.
				$ipKey = (string) self::fingerprintIpKey($file);
				if (
					$this->fingerprintValidator === null
					|| $this->fingerprintValidator->currentFingerprint($ipKey) !== $hash
				) {
					return false;
				}

				continue;
			}

			if (self::valueDependency($file) !== null) {
				if ($hash === '' || $this->currentValue($file) !== $hash) {
					return false;
				}

				continue;
			}

			$absentClass = self::absentClassName($file);
			if ($absentClass !== null) {
				if ($this->reflectionProvider === null || $this->reflectionProvider->hasClass($absentClass)) {
					return false;
				}

				continue;
			}

			if ($this->hash($file) !== $hash) {
				return false;
			}
		}

		return true;
	}

	private static function absentClassName(string $dependencyKey): ?string
	{
		if (strncmp($dependencyKey, self::ABSENT_CLASS_PREFIX, strlen(self::ABSENT_CLASS_PREFIX)) !== 0) {
			return null;
		}

		return (string) substr($dependencyKey, strlen(self::ABSENT_CLASS_PREFIX));
	}

	/**
	 * @return array{string, string}|null
	 */
	private static function valueDependency(string $dependencyKey): ?array
	{
		if (strncmp($dependencyKey, self::VALUE_PREFIX, strlen(self::VALUE_PREFIX)) !== 0) {
			return null;
		}

		$parts = explode("\x1f", (string) substr($dependencyKey, strlen(self::VALUE_PREFIX)), 2);

		return [$parts[0], $parts[1] ?? ''];
	}

	// A value is the same for the whole run, as PHPStan reads it once per run too; null where no extension answers it,
	// which no recorded value equals.
	private function currentValue(string $dependencyKey): ?string
	{
		if (array_key_exists($dependencyKey, $this->currentValues)) {
			return $this->currentValues[$dependencyKey];
		}

		[$extension, $key] = self::valueDependency($dependencyKey) ?? ['', ''];
		$valueExtension = $this->values === null ? null : $this->values->getExtension($extension);

		return $this->currentValues[$dependencyKey] = $valueExtension === null ? null : $valueExtension->getValue($key);
	}

	public function hash(string $file): ?string
	{
		if (array_key_exists($file, $this->hashes)) {
			return $this->hashes[$file];
		}

		$hash = is_file($file) ? sha1_file($file) : false;

		return $this->hashes[$file] = $hash === false ? null : $hash;
	}

}
