<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Control;

final class TreeOtherChild extends Control
{

	protected function createComponentDeep(): TreeLeaf
	{
		return new TreeLeaf();
	}

}
