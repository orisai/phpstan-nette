<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures;

final class FactoryEventsMaker
{

	public static function create(): FactoryEventsPresenter
	{
		return new FactoryEventsPresenter();
	}

}
