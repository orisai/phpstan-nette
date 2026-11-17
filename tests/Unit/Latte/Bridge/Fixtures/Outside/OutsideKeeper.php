<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Application\UI\Control;

final class OutsideKeeper
{

	public Control $kept;

	public function __construct(Control $component)
	{
		$this->kept = $component;
	}

}
