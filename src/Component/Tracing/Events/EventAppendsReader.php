<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Tracing\Support\FirstPartyFileReader;

final class EventAppendsReader implements FirstPartyFileReader
{

	private EventAppendIndex $index;

	public function __construct(EventAppendIndex $index)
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
