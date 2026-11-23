<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\LazyRead;

use Nette\Application\UI\Control;

final class LazyReadGrid extends Control
{

	/** @var list<callable(self): void> */
	public array $onReload = []; // @phpstan-ignore shipmonk.deadProperty.neverRead (fired through SmartObject's magic call)

	public function handleReload(): void
	{
		$this->onReload($this);
	}

}
