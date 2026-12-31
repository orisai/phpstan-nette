<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function is_file;
use function md5_file;

/**
 * The whole text of a file holding an add to a component handed over: the finding names the line of the add.
 */
final class HandedAddValueExtension implements ResultCacheValueExtension
{

	private ComponentTreeValueExtension $files;

	public function __construct(ComponentTreeValueExtension $files)
	{
		$this->files = $files;
	}

	public function getValue(string $key): string
	{
		return is_file($key) ? (string) md5_file($key) : '';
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
