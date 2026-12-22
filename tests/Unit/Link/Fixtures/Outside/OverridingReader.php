<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside;

use Nette\Application\UI\Presenter;

final class OverridingReader extends OverriddenReader
{

	public function read(Presenter $presenter): void
	{
		echo $presenter->getParameter('byOverride');
	}

}
