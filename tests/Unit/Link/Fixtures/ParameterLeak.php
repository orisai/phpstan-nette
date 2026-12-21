<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ParameterLeak
{

	/** @var list<Presenter> */
	public static array $kept = [];

	public static function keep(Presenter $presenter): void
	{
		self::$kept[] = $presenter;
	}

}
