<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;
use Nette\ComponentModel\IContainer;

final class ReplacingControl extends ContainerControl
{

	protected function createComponentInner(): IContainer
	{
		return new OrderControl();
	}

	protected function createComponentSame(): IContainer
	{
		return new Form();
	}

}
