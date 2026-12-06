<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class RemovesFromComponentProperty extends Control
{

	private $items = [];

	public function drop(): void
	{
		unset($this->items['form']);
	}

}
