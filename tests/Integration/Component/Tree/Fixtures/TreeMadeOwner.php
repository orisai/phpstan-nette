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

	protected function createComponentIterated(): Container
	{
		$built = new TreeBuilt();
		$list = [$built];
		foreach ($list as $item) {
			$item->addComponent(new TreeLeaf(), 'late');
		}

		return $built;
	}

	protected function createComponentDestructured(): Container
	{
		[$built, 'other' => $other] = $this->pair();
		$built->addComponent($other, 'late');

		return $built;
	}

	protected function createComponentHandedOn(): Container
	{
		$built = $this->kept();

		return $built[0];
	}

	/**
	 * @return array{TreeBuilt, other: TreeLeaf}
	 */
	private function pair(): array
	{
		return [new TreeBuilt(), 'other' => new TreeLeaf()];
	}

	protected function createComponentPassed(): Container
	{
		$built = new TreeBuilt();
		$this->consume($this->wrap($built));

		return $built;
	}

	/**
	 * @return list<Container>
	 */
	private function wrap(Container $container): array
	{
		return [$container];
	}

	/**
	 * @param list<Container> $containers
	 */
	private function consume(array $containers): void
	{
		foreach ($containers as $container) {
			$container->addComponent(new TreeLeaf(), 'late');
		}
	}

	/**
	 * @return array{TreeBuilt, other: TreeLeaf}
	 */
	private function kept(): array
	{
		$kept = [new TreeBuilt(), 'other' => new TreeLeaf()];
		$kept['other']->getName();

		return $kept;
	}

	protected function createComponentGenerated(): Container
	{
		return $this->factory->create();
	}

}
