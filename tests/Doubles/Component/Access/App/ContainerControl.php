<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;

class ContainerControl extends Control
{

	protected function createComponentInner(): IContainer
	{
		return new Form();
	}

	protected function createComponentSame(): IContainer
	{
		return new Container();
	}

}
