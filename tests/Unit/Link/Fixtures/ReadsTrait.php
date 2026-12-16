<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

trait ReadsTrait
{

	private function fromTrait(): void
	{
		$this->getParameter('fromTrait');
	}

}
