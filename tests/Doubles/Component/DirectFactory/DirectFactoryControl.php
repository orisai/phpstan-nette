<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

use Nette\Application\UI\Control;
use Nette\ComponentModel\Container;

class DirectFactoryControl extends Control
{

	/** @var array<mixed> */
	public array $kept = [];

	private int $deleteGroupActionId = 0;

	public function getDeleteGroupActionId(): int
	{
		if ($this->deleteGroupActionId === 0) {
			$this->createComponentDatagrid();
		}

		return $this->deleteGroupActionId;
	}

	public function calls(self $other, Container $plain): void
	{
		$this->createComponentDatagrid();
		$this->createcomponentdatagrid();
		$other->createComponentDatagrid();
		self::createComponentDatagrid();
		static::createComponentDatagrid();
		DirectFactoryControl::createComponentDatagrid();
		$this->kept[] = [$this, 'createComponentDatagrid'];
		$this->kept['grid'] = $this->createComponentDatagrid();
		$plain->addComponent(new Container(), 'plain');
	}

	public function attaches(DirectFactoryControl $other): void
	{
		$this['datagrid'] = $this->createComponentDatagrid();
		$this->addComponent($this->createComponentPanel(), 'panel');
		$other->offsetSet('datagrid', $other->createComponentDatagrid());
		$this['copy'] = $copy = $this->createComponentPanel();
		$copy->getParent();
		parent::addComponent($this->createComponentPanel(), 'third');
	}

	public function notFactories(Container $plain): bool
	{
		$this->createComponent('datagrid');
		$this->createComponentNoFactory();
		$this->createComponent_lower();
		$plain->getComponent('x', false);

		return is_callable([$this, 'createComponentDatagrid']);
	}

	public function createComponentDatagrid(): Container
	{
		$this->deleteGroupActionId = 7;

		return new Container();
	}

	protected function createComponentPanel(): Container
	{
		return new Container();
	}

	protected function createComponentBox(): Container
	{
		return $this->createComponentPanel();
	}

	public function createComponentNoFactory(): void
	{
	}

	public function createComponent_lower(): void
	{
	}

}
