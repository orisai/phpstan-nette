<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Control;

final class PagerControl extends Control
{

	/** @persistent */
	public $page = 1;

	public function handleGo(): void
	{
	}

}
