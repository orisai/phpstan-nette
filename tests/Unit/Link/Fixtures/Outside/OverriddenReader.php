<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside;

use Nette\Application\UI\Presenter;

class OverriddenReader
{

	public function read(Presenter $presenter): void
	{
		echo $presenter->getParameter('followed');
	}

}
