<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing;

use InvalidArgumentException;
use function array_key_exists;
use function array_keys;
use function array_values;
use function gettype;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function sprintf;
use function var_export;

// The options under parameters.orisai.trace, every key defaulted by the core's extension.neon.

/**
 * @internal
 */
final class TraceConfiguration
{

	private const PATH = ['parameters', 'orisai', 'trace'];

	private const KEYS = ['traceModelledBodies', 'buildWorkers', 'packageType', 'testPaths'];

	private bool $traceModelledBodies;

	private ?int $buildWorkers;

	/** @var 'project'|'library'|null */
	private ?string $packageType;

	/** @var list<string>|null */
	private ?array $testPaths;

	/**
	 * @param array<mixed> $config
	 */
	public function __construct(array $config)
	{
		foreach (array_keys($config) as $key) {
			if (!in_array($key, self::KEYS, true)) {
				throw new InvalidArgumentException(sprintf("Unexpected item '%s'.", self::path((string) $key)));
			}
		}

		foreach (self::KEYS as $key) {
			if (!array_key_exists($key, $config)) {
				throw new InvalidArgumentException(sprintf("The mandatory item '%s' is missing.", self::path($key)));
			}
		}

		$traceModelledBodies = $config['traceModelledBodies'];
		if (!is_bool($traceModelledBodies)) {
			throw self::expected('traceModelledBodies', 'bool', $traceModelledBodies);
		}

		$buildWorkers = $config['buildWorkers'];
		if ($buildWorkers !== null && (!is_int($buildWorkers) || $buildWorkers < 1)) {
			throw self::expected('buildWorkers', 'int in range 1.. or null', $buildWorkers);
		}

		$packageType = $config['packageType'];
		if ($packageType !== null && $packageType !== 'project' && $packageType !== 'library') {
			throw self::expected('packageType', "'project'|'library'|null", $packageType);
		}

		$testPaths = null;
		if ($config['testPaths'] !== null) {
			if (!is_array($config['testPaths']) || array_values($config['testPaths']) !== $config['testPaths']) {
				throw self::expected('testPaths', 'list or null', $config['testPaths']);
			}

			$testPaths = [];
			foreach ($config['testPaths'] as $index => $path) {
				if (!is_string($path)) {
					throw self::expected("testPaths\u{a0}›\u{a0}" . $index, 'string', $path);
				}

				$testPaths[] = $path;
			}
		}

		$this->traceModelledBodies = $traceModelledBodies;
		$this->buildWorkers = $buildWorkers;
		$this->packageType = $packageType;
		$this->testPaths = $testPaths;
	}

	public function traceModelledBodies(): bool
	{
		return $this->traceModelledBodies;
	}

	public function buildWorkers(): ?int
	{
		return $this->buildWorkers;
	}

	/**
	 * @return 'project'|'library'|null
	 */
	public function packageType(): ?string
	{
		return $this->packageType;
	}

	/**
	 * @return list<string>|null
	 */
	public function testPaths(): ?array
	{
		return $this->testPaths;
	}

	private static function path(string $key): string
	{
		return implode("\u{a0}›\u{a0}", [...self::PATH, $key]);
	}

	/**
	 * @param mixed $value
	 */
	private static function expected(string $key, string $type, $value): InvalidArgumentException
	{
		$given = is_bool($value) || is_int($value) || is_string($value) || $value === null
			? var_export($value, true)
			: gettype($value);

		return new InvalidArgumentException(
			sprintf("The item '%s' expects to be %s, %s given.", self::path($key), $type, $given),
		);
	}

}
