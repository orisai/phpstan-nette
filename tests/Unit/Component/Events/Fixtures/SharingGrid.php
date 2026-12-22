<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Control;

final class SharingGrid extends Control
{

	/** @var list<callable(self): void> */
	public array $onShare = []; // @phpstan-ignore shipmonk.deadProperty.neverRead (fired through SmartObject's magic call)

	public function render(): void
	{
		$this->onShare($this);
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}
