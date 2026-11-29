<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Tracing\Support\FirstPartyFileReader;

final class RegistrationFactsReader implements FirstPartyFileReader
{

	private bool $enabled;

	private RegistrationIndex $index;

	public function __construct(bool $enabled, RegistrationIndex $index)
	{
		$this->enabled = $enabled;
		$this->index = $index;
	}

	public function read(string $file): void
	{
		if ($this->enabled) {
			$this->index->prime($file);
		}
	}

	public function finish(): void
	{
		// The index keeps each file's facts as it reads them.
	}

}
