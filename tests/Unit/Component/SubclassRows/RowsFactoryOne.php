<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

final class RowsFactoryOne extends RowsAbstractFactoryControl
{

	protected function createComponentGrid(): RowsChild
	{
		$grid = new RowsChild();
		$grid->addComponent(new RowsLeaf(), 'inner');
		$grid->addComponent(new RowsLeaf(), 'some');

		return $grid;
	}

}
