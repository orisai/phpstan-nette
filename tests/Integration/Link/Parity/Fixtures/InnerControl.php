<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Control;

final class InnerControl extends Control
{

	public function handleDeep(string $mode): void
	{
	}

}
