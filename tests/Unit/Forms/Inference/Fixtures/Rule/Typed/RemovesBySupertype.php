<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;

final class RemovesBySupertype
{

	public function detach(IContainer $container, IComponent $child): void
	{
		$container->removeComponent($child);
	}

}
