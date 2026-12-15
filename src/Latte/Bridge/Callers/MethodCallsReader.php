<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Support\StoringFileReader;
use function substr;

final class MethodCallsReader implements StoringFileReader
{

	private MethodCallIndex $index;

	public function __construct(MethodCallIndex $index)
	{
		$this->index = $index;
	}

	public function read(string $file): void
	{
		$this->index->prime($file);
	}

	public function store(string $file): void
	{
		if (substr($file, -4) === '.php') {
			$this->index->prime($file);
		}
	}

	public function finish(): void
	{
		// The index keeps each file's facts as it reads them.
	}

}
