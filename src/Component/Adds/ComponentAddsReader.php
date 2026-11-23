<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\FirstPartyFileReader;

final class ComponentAddsReader implements FirstPartyFileReader
{

	private ComponentAddIndex $index;

	public function __construct(ComponentAddIndex $index)
	{
		$this->index = $index;
	}

	public function read(string $file): void
	{
		$this->index->prime($file);
	}

	public function finish(): void
	{
		$this->index->persist();
	}

}
