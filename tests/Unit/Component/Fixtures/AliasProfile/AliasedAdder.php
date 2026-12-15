<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\AliasProfile;

use Nette\Application\UI\Control;

final class AliasedAdder
{

	public function wire(AliasedControl $control): void
	{
		$control->addComponent(new Control(), 'outside');
	}

}
