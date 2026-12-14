<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

final class UnrelatedSetFileServiceFixture
{

	/**
	 * A factory method returning an unrelated, non-template receiver that setFile() is called on.
	 */
	public function create(): self
	{
		return $this;
	}

	public function setFile(string $name): self
	{
		return $this;
	}

}
