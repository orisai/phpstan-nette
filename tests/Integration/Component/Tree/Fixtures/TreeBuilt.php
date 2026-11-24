<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\ComponentModel\Container;

final class TreeBuilt extends Container
{

	public function __construct()
	{
		$this->addComponent(new TreeLeaf(), 'leaf');
	}

}
