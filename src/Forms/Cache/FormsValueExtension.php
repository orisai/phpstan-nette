<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Tracing\Support\PhpstanRuntimeStubs;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function rtrim;
use function strlen;
use function strncmp;
use function substr;
use const DIRECTORY_SEPARATOR;

final class FormsValueExtension implements ResultCacheValueExtension
{

	private const SOURCE_PREFIX = "source\0";

	private const CONTRIBUTORS_PREFIX = "contributors\0";

	private RegistrationIndex $registrationIndex;

	private string $projectRoot;

	private TokenFactsStore $tokenFacts;

	public function __construct(
		RegistrationIndex $registrationIndex,
		string $projectRoot,
		?TokenFactsStore $tokenFacts = null
	)
	{
		$this->registrationIndex = $registrationIndex;
		$this->tokenFacts = $tokenFacts ?? new TokenFactsStore();
		$this->projectRoot = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
	}

	// A shape reads a file's tokens, never its layout: reformatting or commenting a builder must not
	// re-analyse the files reading its shapes.
	public static function sourceKey(string $file): string
	{
		return self::SOURCE_PREFIX . $file;
	}

	// The contributor set of an interprocedural shape key: a registration appearing in or leaving any
	// file of the universe moves it, which no per-file dependency can see.
	public static function contributorsKey(string $ipKey): string
	{
		return self::CONTRIBUTORS_PREFIX . $ipKey;
	}

	public function getValue(string $key): string
	{
		PhpstanRuntimeStubs::ensureLoaded();

		if (self::hasPrefix($key, self::SOURCE_PREFIX)) {
			return $this->tokenFacts->digestOf(substr($key, strlen(self::SOURCE_PREFIX)));
		}

		if (self::hasPrefix($key, self::CONTRIBUTORS_PREFIX)) {
			return $this->registrationIndex->currentFingerprint(substr($key, strlen(self::CONTRIBUTORS_PREFIX)))
				?? 'unavailable';
		}

		return 'unknown';
	}

	public function keyToResultCache(string $key): string
	{
		if (self::hasPrefix($key, self::SOURCE_PREFIX)) {
			$file = substr($key, strlen(self::SOURCE_PREFIX));
			if (strncmp($file, $this->projectRoot, strlen($this->projectRoot)) === 0) {
				return self::SOURCE_PREFIX . substr($file, strlen($this->projectRoot));
			}
		}

		return $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		if (self::hasPrefix($storedKey, self::SOURCE_PREFIX)) {
			$file = substr($storedKey, strlen(self::SOURCE_PREFIX));
			if (
				$file !== ''
				&& $file[0] !== '/'
				&& $file[0] !== '\\'
				&& !self::hasPrefix($file, 'phar://')
				&& substr($file, 1, 1) !== ':'
			) {
				return self::SOURCE_PREFIX . $this->projectRoot . $file;
			}
		}

		return $storedKey;
	}

	private static function hasPrefix(string $value, string $prefix): bool
	{
		return strncmp($value, $prefix, strlen($prefix)) === 0;
	}

}
