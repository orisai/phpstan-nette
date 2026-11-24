<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolvedVendor;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;

class ParentTakingGrid extends Control
{

	public function __construct(?IContainer $parent = null, ?string $name = null)
	{
		if ($parent !== null && $name !== null) {
			$parent->addComponent($this, $name);
		}
	}

}
