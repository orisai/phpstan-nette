<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\SmartObject;

final class EventfulWidget
{

	use SmartObject;

	/** @var list<callable(string): void> */
	public array $onLoad = [];

	public function load(): void
	{
		$this->onLoad('loaded');
	}

}
