<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\Tests;

use Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\App\DoubleLeaf;
use Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\App\FakedControl;

final class FakeFakedControl extends FakedControl
{

	protected function createComponentFaked(): DoubleLeaf
	{
		return new DoubleLeaf();
	}

}
