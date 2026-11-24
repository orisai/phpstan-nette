<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

final class NotAContainer
{

	public function createComponentGrid(): self
	{
		return $this;
	}

	public function run(): void
	{
		$this->createComponentGrid();
		$callable = [$this, 'createComponentGrid'];
		$callable();
	}

}
