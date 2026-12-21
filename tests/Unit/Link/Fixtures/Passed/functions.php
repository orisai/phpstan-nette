<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

function passed_read(Presenter $presenter): void
{
	$presenter->getParameter('function');
}
