<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

final class ClassProbeOverridingControl extends ClassProbeBaseControl
{

	protected function createTemplate(?string $class = null): Template
	{
		return Control::createTemplate();
	}

}
