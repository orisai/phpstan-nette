<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\Container;

final class DeleteGroupControl extends Control
{

	private int $deleteGroupActionId = 0;

	public function getDeleteGroupActionId(): int
	{
		if ($this->deleteGroupActionId === 0) {
			$this->createComponentDatagrid();
		}

		return $this->deleteGroupActionId;
	}

	public function directThenRead(): void
	{
		$direct = $this->createComponentDatagrid();
		$read = $this['datagrid'];
		$read->lookup(Presenter::class);
		$direct->lookup(Presenter::class);
	}

	public function directOnly(): void
	{
		$direct = $this->createComponentDatagrid();
		$direct->lookup(Presenter::class);
	}

	public function attachedExplicitly(): void
	{
		$this['datagrid'] = $assigned = $this->createComponentDatagrid();
		$assigned->lookup(Presenter::class);
		$this->removeComponent($assigned);
		$this->addComponent($added = $this->createComponentDatagrid(), 'datagrid');
		$added->lookup(Presenter::class);
	}

	public function directThenCheck(): bool
	{
		$this->createComponentDatagrid();
		$this->removeComponent($this['datagrid']);

		return isset($this['datagrid']);
	}

	public function onAnother(): void
	{
		$other = new self();
		$direct = $other->createComponentDatagrid();
		$direct->lookup(Presenter::class);
		$other['datagrid']->lookup(Container::class);
	}

	public function createComponentDatagrid(): Container
	{
		$this->deleteGroupActionId = 7;

		return new Container();
	}

}
