<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;

final class PrecisionStaticHelper
{

	public static function touch(Control $control): void
	{
		$control->getPresenter()->getName();
	}

}
