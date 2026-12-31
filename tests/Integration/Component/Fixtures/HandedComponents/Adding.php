<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use Nette\Forms\Container;

trait Adding
{

	private function fillShared(Container $container): void
	{
		$container->addText('shared'); // Adding::fillShared() handed unnamed by render(), OtherControl::render()
	}

}
