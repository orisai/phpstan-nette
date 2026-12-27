<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Later;

use Nette\ComponentModel\IComponent;

interface GridFactory
{

	/** @param callable(): void ...$handlers */
	public function create(callable ...$handlers): IComponent;

}
