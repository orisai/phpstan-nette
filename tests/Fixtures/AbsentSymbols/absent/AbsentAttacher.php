<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class AbsentAttacher
{

	public static function attach(Control $x): void
	{
		$x->addComponent(new Known(), 'made');
	}

}
