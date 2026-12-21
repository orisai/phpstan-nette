<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

abstract class PassedBaseHelper
{

	use PassedReadsTrait;

	public static function fromParent(Presenter $presenter): void
	{
		$presenter->getParameter('fromParent');
		static::fromTrait($presenter);
	}

	abstract public function abstractRead(Presenter $presenter): void;

}
