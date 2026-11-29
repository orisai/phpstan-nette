<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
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

	private TokenFactsStore $tokenFacts;

	public function __construct(string $projectRoot, ?TokenFactsStore $tokenFacts = null)
	{
		$this->projectRoot = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
		$this->tokenFacts = $tokenFacts ?? new TokenFactsStore();
	}

	public function getValue(string $key): string
	{
		return $this->tokenFacts->digestOf($key);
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
