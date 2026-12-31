<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use Nette\Forms\Container;

function fillByFunction(Container $container): void
{
	$container->addText('called'); // fillByFunction() handed unnamed by MoreControl::render()
}
