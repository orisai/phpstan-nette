<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\ComponentModel\IContainer;
use Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolvedVendor\ParentTakingGrid;

final class ForwardingGrid extends ParentTakingGrid
{

	public function __construct(?IContainer $parent = null, ?string $name = null)
	{
		parent::__construct($parent, $name);
	}

}
