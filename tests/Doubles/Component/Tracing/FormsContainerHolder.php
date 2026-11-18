<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;

final class FormsContainerHolder
{

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	public function release(IComponent $component): void
	{
		$this->container->removeComponent($component);
	}

}
