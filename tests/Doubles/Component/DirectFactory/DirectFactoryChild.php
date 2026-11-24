<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;

final class DirectFactoryChild extends DirectFactoryControl
{

	public function createComponentDatagrid(): Container
	{
		$grid = parent::createComponentDatagrid();
		$grid->addComponent(new Container(), 'inner');

		return $grid;
	}

	protected function createComponentPanel(): Container
	{
		return parent::createComponentDatagrid();
	}

	protected function createComponent(string $name): ?IComponent
	{
		return $name === 'box' ? $this->createComponentBox() : parent::createComponent($name);
	}

}
