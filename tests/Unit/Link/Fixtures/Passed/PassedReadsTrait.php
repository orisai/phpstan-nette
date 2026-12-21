<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

trait PassedReadsTrait
{

	public static function fromTrait(Presenter $presenter): void
	{
		$presenter->getParameter('fromTrait');
	}

}
