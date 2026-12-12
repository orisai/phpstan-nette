<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use Closure;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_key_exists;
use function array_key_last;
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

	/** @var array<string, array{string, string|null}> */
	private array $decoded = [];

	/** @var array<string, true> */
	private array $handed = [];

	private int $handedContext = -1;

	private int $handedOver = 0;

	/** @var Closure(MutatingScope): bool */
	private Closure $insideWalk;

	public function __construct(
		?ReflectionProvider $reflectionProvider = null,
		?ValueDependencyCollector $values = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->values = $values;
		// What ValueDependencyCollector::record() is told by the scope.
		$this->insideWalk = Closure::bind(
			static fn (MutatingScope $scope): bool => $scope->services->nodeCallback !== null,
			null,
			MutatingScope::class,
		);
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

	// Into the innermost frame: a nested read is a dependency of every enclosing shape too, which endFrame() hands over.
	public function record(string $file): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$hash = $this->hash($file);
		if ($hash === null) {
			return;
		}

		$this->frames[$top][$file] = $hash;
	}

	public static function absentClassDependencyKey(string $className): string
	{
		return self::ABSENT_CLASS_PREFIX . ltrim($className, '\\');
	}

	public function recordAbsentClass(string $className): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$this->frames[$top][self::absentClassDependencyKey($className)] = '';
	}

	public function recordValue(string $extension, string $key): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$dependency = self::VALUE_PREFIX . $extension . "\x1f" . $key;
		$this->frames[$top][$dependency] = $this->currentValue($dependency) ?? '';
	}

	/**
	 * Record a key's contributor fingerprint into the active frames. An entry answered inside a frame
	 * EMBEDS that answer, whose correctness depends on the key's contributor set (which sites register
	 * for it) — a set no per-file dependency captures, since a registration in a file created after the
	 * entry was written never appears among the recorded files. On the next run stillValid refolds the
	 * universe and re-derives the fingerprint; a moved set invalidates the entry.
	 */
	public function recordFingerprint(string $ipKey, string $fingerprint): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$this->frames[$top][self::FINGERPRINT_PREFIX . $ipKey] = $fingerprint;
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
		if ($dependencies === []) {
			return $value;
		}

		$handedAs = $this->handedAs($tracker);
		foreach ($dependencies as $key => $_) {
			if ($handedAs !== null) {
				if (isset($this->handed[$handedAs . $key])) {
					continue;
				}

				$this->handed[$handedAs . $key] = true;
			}

			$this->handedOver++;
			[$target, $valueKey] = $this->decoded[$key] ??= self::decode($key);
			if ($valueKey === null) {
				$tracker->trackClassDependency($target);
			} else {
				// @phpstan-ignore argument.type (a class-string recorded by recordValue() or FormsValueExtension)
				$tracker->trackValueDependency($target, $valueKey);
			}
		}

		return $value;
	}

	// The dependencies track() handed to a tracker.
	public function handedOver(): int
	{
		return $this->handedOver;
	}

	/**
	 * @return array<string, string>
	 */
	public function endFrame(): array
	{
		$frame = array_pop($this->frames) ?? [];
		$top = array_key_last($this->frames);
		if ($top !== null) {
			foreach ($frame as $key => $hash) {
				$this->frames[$top][$key] = $hash;
			}
		}

		return $frame;
	}

	/**
	 * @param array<string, string> $dependencies
	 */
	public function replay(array $dependencies): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		foreach ($dependencies as $file => $hash) {
			$this->frames[$top][$file] = $hash;
		}
	}

	// PHPStan records a dependency for the analysed file, and outside its walk for the scope's file as well
	// (ValueDependencyCollector::record()), so a key handed over again in the same context and on the same side of the
	// walk records nothing new. Null where that is not known: everything is handed over.
	private function handedAs(DependencyTracker $tracker): ?string
	{
		// @phpstan-ignore phpstanApi.class (the scope ValueDependencyCollector reads)
		if (!$tracker instanceof MutatingScope) {
			return null;
		}

		// @phpstan-ignore phpstanApi.method (changes whenever what PHPStan records a dependency for does)
		$context = ValueDependencyCollector::getContext();
		if ($context !== $this->handedContext) {
			$this->handedContext = $context;
			$this->handed = [];
		}

		return (($this->insideWalk)($tracker) ? '' : $tracker->getFile()) . "\0";
	}

	/**
	 * @return array{string, string|null}
	 */
	private static function decode(string $key): array
	{
		$absentClass = self::absentClassName($key);
		if ($absentClass !== null) {
			return [$absentClass, null];
		}

		$valueDependency = self::valueDependency($key);
		if ($valueDependency !== null) {
			return $valueDependency;
		}

		$ipKey = self::fingerprintIpKey($key);

		return [
			FormsValueExtension::class,
			$ipKey === null ? FormsValueExtension::sourceKey($key) : FormsValueExtension::contributorsKey($ipKey),
		];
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
