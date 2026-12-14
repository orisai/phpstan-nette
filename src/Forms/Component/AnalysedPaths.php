<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use function realpath;
use function strlen;
use function strncmp;
use const DIRECTORY_SEPARATOR;

final class AnalysedPaths
{

	/**
	 * The declared paths with every symlink resolved once, so the containment test is a string comparison, not a syscall.
	 *
	 * @var list<string>
	 */
	private array $bases;

	/** @var array<string, bool> */
	private array $memo = [];

	/**
	 * @param list<string> $paths
	 */
	public function __construct(array $paths)
	{
		$bases = [];
		foreach ($paths as $path) {
			$real = realpath($path);
			$bases[] = $real === false ? $path : $real;
		}

		$this->bases = $bases;
	}

	public function isAnalysed(string $file): bool
	{
		return $this->memo[$file] ??= $this->contains($file);
	}

	private function contains(string $file): bool
	{
		$real = realpath($file);
		$file = $real === false ? $file : $real;

		foreach ($this->bases as $base) {
			if ($file === $base || strncmp($file, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) === 0) {
				return true;
			}
		}

		return false;
	}

}
