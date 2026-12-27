<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

trait AbsentComponents
{

	protected function createComponentMade(): Control
	{
		return new Known();
	}

}
