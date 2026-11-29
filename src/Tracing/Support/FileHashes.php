<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use function is_file;
use function sha1_file;

// A run sees one state of the files, so a file many kept answers depend on (a base presenter, a trait) is hashed once.
final class FileHashes
{

	/** @var array<string, string> */
	private array $hashes = [];

	// The content hash of the file, '' where there is no file.
	public function of(string $file): string
	{
		return $this->hashes[$file] ??= is_file($file) ? (string) @sha1_file($file) : '';
	}

}
