<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

class RowsOrderControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new RowsLeaf(), 'note');
	}

	public function render(): void
	{
		$this['name']->getName();
		$this['note']->getName();
		$this['email']->getName();
		$this['nope']->getName();
		$this['summary']->getName();
	}

	protected function createComponentName(): RowsLeaf
	{
		return new RowsLeaf();
	}

}
