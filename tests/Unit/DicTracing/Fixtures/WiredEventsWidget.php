<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures;

use Nette\SmartObject;

final class WiredEventsWidget
{

	use SmartObject;

	/** @var list<callable(): void> */
	public array $onLoad = [];

}
