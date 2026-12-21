<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

final class PassedChildHelper extends PassedBaseHelper
{

	public static function viaParent(Presenter $presenter): void
	{
		parent::fromParent($presenter);
		self::own($presenter);
	}

	public function abstractRead(Presenter $presenter): void
	{
	}

	private static function own(Presenter $presenter): void
	{
		$presenter->getParameters()['own'];
	}

}
