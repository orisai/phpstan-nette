<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ActionHelper
{

	public static function check(Presenter $presenter): bool
	{
		return $presenter->getParameter(Presenter::ActionKey) === 'edit';
	}

}
