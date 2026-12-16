<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Control;

final class ProbeControl extends Control
{

	public function handleToggle(int $id): void
	{
	}

	public function links(): void
	{
		$this->link(':Target:show', 1);
		$this->link('toggle', 1);
		$this->link('toggle!', 1);
		$this->link('toggle');
		$this->link('toggle', 'abc');
		$this->link('nope');
		$this->link('inner:deep');
		$this->link('this', 1);
		$this->link('toggle', ['id' => 1, 'other' => 2]);
	}

}
