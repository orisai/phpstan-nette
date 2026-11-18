<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

class OutsideKeptGrid
{

	/** @var list<OutsideKeptAction> */
	private array $actions = [];

	public function addActionHref(string $name, string $href): OutsideKeptAction
	{
		return $this->actions[] = new OutsideKeptAction($name, $href);
	}

}
