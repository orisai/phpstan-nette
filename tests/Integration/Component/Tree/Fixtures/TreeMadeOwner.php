<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Control;
use Nette\ComponentModel\Container;

final class TreeMadeOwner extends Control
{

	private TreeMaker $maker;

	private TreeBuiltFactory $factory;

	public function __construct(TreeMaker $maker, TreeBuiltFactory $factory)
	{
		$this->maker = $maker;
		$this->factory = $factory;
	}

	protected function createComponentStatic(): Container
	{
		return TreeMaker::make();
	}

	protected function createComponentLocal(): Container
	{
		$maker = $this->maker;

		return $maker->build();
	}

	protected function createComponentStored(): Container
	{
		$built = new TreeBuilt();
		$list = [$built];
		$list[0]->addComponent(new TreeLeaf(), 'late');

		return $built;
	}

	protected function createComponentGenerated(): Container
	{
		return $this->factory->create();
	}

}
