<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;

class ExistenceControl extends Control
{

	public function render(): void
	{
		$this['nope']->getName();
	}

}
