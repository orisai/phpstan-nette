<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures;

trait EventSendersProbeFiring
{

	public function fireTraited(): void
	{
		$this->onTraited($this);
	}

}
