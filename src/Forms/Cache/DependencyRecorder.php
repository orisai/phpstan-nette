<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use Closure;
use OriPhpstan\Trace\Support\FileHashes;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_diff_key;
use function array_key_exists;
use function array_key_last;
use function array_pop;
use function explode;
use function ltrim;
use function strlen;
use function strncmp;
use function substr;

final class DependencyRecorder
{

	/** What the key of every dependency but a file starts with: no path contains a NUL byte. */
	private const NO_FILE = "\0";

	/** Prefix of a dependency key holding a contributor fingerprint; the ipKey follows. */
	private const FINGERPRINT_PREFIX = self::NO_FILE . "fingerprint\x1f";

	private const ABSENT_CLASS_PREFIX = self::NO_FILE . "absentClass\x1f";

	/**
	 * Prefix of a dependency key holding a value a ResultCacheValueExtension answers; the extension class and the key follow.
	 */
	private const VALUE_PREFIX = self::NO_FILE . "value\x1f";

	/** @var list<array<string, string>> */
	private array $frames = [];

	private FileHashes $fileHashes;

	private ?FingerprintValidator $fingerprintValidator = null;

	private ?ReflectionProvider $reflectionProvider;

	private ?ValueDependencyCollector $values;

	/** @var array<string, string|null> */
	private array $currentValues = [];

	/** @var array<string, array{string, string|null}> */
	private array $decoded = [];

	/** @var array<string, array<string, string>> */
	private array $handed = [];

	private int $handedContext = -1;

	private int $handedOver = 0;

	/** @var Closure(MutatingScope): bool */
	private Closure $insideWalk;

	public function __construct(
		?ReflectionProvider $reflectionProvider = null,
		?ValueDependencyCollector $values = null,
		?FileHashes $fileHashes = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->values = $values;
		$this->fileHashes = $fileHashes ?? new FileHashes();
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

	/**
	 * Computes the value with the dependencies it read; a memo serving the value must replay them on every later read.
	 *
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
	 * Detaches the whole frame stack, so a nested computation records into a clean slate.
	 *
	 * @return list<array<string, string>> the detached frames, for restoreFrames()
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

	/**
	 * Records the file into the innermost frame; endFrame() hands it over to the enclosing frames.
	 */
	public function record(string $file): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		if (isset($this->frames[$top][$file])) {
			return;
		}

		$hash = $this->hash($file);
		if ($hash !== null) {
			$this->frames[$top][$file] = $hash;
		}
	}

	/**
	 * The files among the dependencies, and the dependencies on anything else.
	 *
	 * @param array<string, string> $dependencies
	 * @return array{list<string>, array<string, string>}
	 */
	public static function split(array $dependencies): array
	{
		$files = [];
		$others = [];
		foreach ($dependencies as $key => $value) {
			if (strncmp($key, self::NO_FILE, 1) === 0) {
				$others[$key] = $value;
			} else {
				$files[] = $key;
			}
		}

		return [$files, $others];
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

	public static function valueDependencyKey(string $extension, string $key): string
	{
		return self::VALUE_PREFIX . $extension . "\x1f" . $key;
	}

	public function recordValue(string $extension, string $key): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$dependency = self::valueDependencyKey($extension, $key);
		$this->frames[$top][$dependency] = $this->currentValue($dependency) ?? '';
	}

	/**
	 * Records a key's contributor fingerprint into the active frames; stillValid() refolds the universe and compares it.
	 */
	public function recordFingerprint(string $ipKey, string $fingerprint): void
	{
		$top = array_key_last($this->frames);
		if ($top === null) {
			return;
		}

		$this->frames[$top][self::FINGERPRINT_PREFIX . $ipKey] = $fingerprint;
	}

	/**
	 * Hands whatever the computation reads to the tracker as dependencies of the analysed file.
	 *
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
		if ($handedAs !== null) {
			$this->handed[$handedAs] ??= [];
			$dependencies = array_diff_key($dependencies, $this->handed[$handedAs]);
			$this->handed[$handedAs] += $dependencies;
		}

		foreach ($dependencies as $key => $_) {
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

	/**
	 * The number of dependencies track() handed to a tracker.
	 */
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
		$this->replay($frame);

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

		if ($this->frames[$top] === []) {
			$this->frames[$top] = $dependencies;
		} else {
			$this->frames[$top] += $dependencies;
		}
	}

	/**
	 * The side of PHPStan's walk a handed dependency is recorded for: the analysed file, outside the walk the scope's file.
	 *
	 * @return string|null null where not known: everything is handed over
	 */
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

		return ($this->insideWalk)($tracker) ? '' : $tracker->getFile();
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
				// An unverifiable fingerprint (no validator, universe unenumerable) invalidates the entry.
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

	/**
	 * The value an extension answers for the key, read once per run as PHPStan reads it.
	 *
	 * @return string|null null where no extension answers it, which no recorded value equals
	 */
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
		$hash = $this->fileHashes->of($file);

		return $hash === '' ? null : $hash;
	}

}
