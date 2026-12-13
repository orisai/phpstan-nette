<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Trace\Support\FirstPartyFileReader;

final class MethodCallsReader implements FirstPartyFileReader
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

	public function finish(): void
	{
		// The index keeps each file's facts as it reads them.
	}

}
