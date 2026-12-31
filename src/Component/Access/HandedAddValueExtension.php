<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Trace\Support\FileHashes;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

/**
 * The whole text of a file holding an add to a component handed over: the finding names the line of the add.
 */
final class HandedAddValueExtension implements ResultCacheValueExtension
{

	private ComponentTreeValueExtension $files;

	private FileHashes $hashes;

	public function __construct(ComponentTreeValueExtension $files, FileHashes $hashes)
	{
		$this->files = $files;
		$this->hashes = $hashes;
	}

	public function getValue(string $key): string
	{
		return $this->hashes->ofContent($key);
	}

	public function keyToResultCache(string $key): string
	{
		return $this->files->keyToResultCache($key);
	}

	public function keyFromResultCache(string $storedKey): string
	{
		return $this->files->keyFromResultCache($storedKey);
	}

}
