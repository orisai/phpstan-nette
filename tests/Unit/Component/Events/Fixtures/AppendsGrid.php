<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Control;

final class AppendsGrid extends Control
{

	/** @var list<callable(self): void> */
	public array $onReload = [];

	public function handleReload(): void
	{
		$this->onReload($this);
	}

	public function render(): void
	{
		$this->template->title = 'Grid';
		$this->template->render(__DIR__ . '/grid.latte');
	}

}
