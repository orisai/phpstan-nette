<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Support\SourceTokenDigest;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function rtrim;
use function strlen;
use function strncmp;
use function substr;
use const DIRECTORY_SEPARATOR;

// The tokens of a file a component tree answer was read from: a body edit re-analyses the readers, a comment does not.
final class ComponentTreeValueExtension implements ResultCacheValueExtension
{

	private string $projectRoot;

	private SourceTokenDigest $digest;

	public function __construct(string $projectRoot)
	{
		$this->projectRoot = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
		$this->digest = new SourceTokenDigest();
	}

	public function getValue(string $key): string
	{
		return $this->digest->of($key);
	}

	public function keyToResultCache(string $key): string
	{
		return strncmp($key, $this->projectRoot, strlen($this->projectRoot)) === 0
			? substr($key, strlen($this->projectRoot))
			: $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		if (
			$storedKey === ''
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
