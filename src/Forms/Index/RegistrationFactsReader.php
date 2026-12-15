<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Support\StoringFileReader;

final class RegistrationFactsReader implements StoringFileReader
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

	public function store(string $file): void
	{
		if ($this->enabled) {
			$this->index->store($file);
		}
	}

	public function finish(): void
	{
		if ($this->enabled) {
			$this->index->prepare();
		}
	}

}
