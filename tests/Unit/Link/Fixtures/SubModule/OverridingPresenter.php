<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

final class OverridingPresenter extends ChosenPresenter
{

	public static function overridden(): string
	{
		return ':Sub:Sign:out';
	}

}
