<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLine;

use Nette\Application\UI\Control;

final class OneLineGrid extends Control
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
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}
