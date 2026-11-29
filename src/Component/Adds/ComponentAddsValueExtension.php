<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Nette\Support\ConfiguredCalls;
use OriPhpstan\Nette\Tracing\Support\TestCode;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function rtrim;
use function strlen;
use function strncmp;
use function substr;
use const DIRECTORY_SEPARATOR;

// What the facts a worker resolves depend on beside the files: which installed packages relate to the component model
// (PACKAGES), what a DI configuration may call (CONFIGURED), and for a file whether it is test code whose adds do not
// count (its path).
final class ComponentAddsValueExtension implements ResultCacheValueExtension
{

	public const PACKAGES = 'packages';

	public const CONFIGURED = 'configured';

	private ComponentModelPackages $packages;

	private TestCode $testCode;

	private string $projectRoot;

	private ConfiguredCalls $configured;

	public function __construct(
		ComponentModelPackages $packages,
		TestCode $testCode,
		string $projectRoot,
		ConfiguredCalls $configured
	)
	{
		$this->configured = $configured;
		$this->packages = $packages;
		$this->testCode = $testCode;
		$this->projectRoot = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
	}

	public function getValue(string $key): string
	{
		if ($key === self::PACKAGES) {
			return $this->packages->digest();
		}

		if ($key === self::CONFIGURED) {
			return $this->configured->digest();
		}

		return $this->testCode->isExcluded($key) ? 'test' : '';
	}

	public function keyToResultCache(string $key): string
	{
		return $key !== self::PACKAGES && $key !== self::CONFIGURED && strncmp(
			$key,
			$this->projectRoot,
			strlen($this->projectRoot),
		) === 0
			? substr($key, strlen($this->projectRoot))
			: $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		if (
			$storedKey === self::PACKAGES
			|| $storedKey === self::CONFIGURED
			|| $storedKey === ''
			|| $storedKey[0] === '/'
			|| $storedKey[0] === '\\'
			|| strncmp($storedKey, 'phar://', 7) === 0
			|| substr($storedKey, 1, 1) === ':'
		) {
			return $storedKey;
		}

		return $this->projectRoot . $storedKey;
	}

}
