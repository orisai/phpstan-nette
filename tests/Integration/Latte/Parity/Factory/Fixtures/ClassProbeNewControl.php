<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures;

use Latte\Engine;
use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

final class ClassProbeNewControl extends Control
{

	protected function createTemplate(?string $class = null): Template
	{
		return new ClassProbeTemplate(new Engine());
	}

}
