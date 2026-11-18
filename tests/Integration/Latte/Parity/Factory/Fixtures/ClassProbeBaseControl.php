<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

abstract class ClassProbeBaseControl extends Control
{

	protected function createTemplate(?string $class = null): Template
	{
		return parent::createTemplate(ClassProbeTemplate::class);
	}

}
