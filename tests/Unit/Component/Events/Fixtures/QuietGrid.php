<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Control;

final class QuietGrid extends Control
{

	/** @var list<callable(): void> */
	public array $onQuiet = []; // @phpstan-ignore shipmonk.deadProperty.neverRead (fired through SmartObject's magic call)

	public function handleQuiet(): void
	{
		$this->onQuiet();
	}

	public function render(): void
	{
		$this->template->title = 'Quiet';
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}
