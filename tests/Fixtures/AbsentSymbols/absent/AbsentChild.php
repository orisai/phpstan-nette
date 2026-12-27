<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class AbsentChild extends Control
{

	protected function createComponentMade(): Known
	{
		return new Known();
	}

}
