<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

trait DestinationsTrait
{

	private function ofTrait(): string
	{
		return self::OWN;
	}

	private function linkOfTrait(bool $flag): void
	{
		$target = $this->ofTrait();
		$this->link($target);
	}

}
