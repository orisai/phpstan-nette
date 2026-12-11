<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

final class RowsSummaryOrderControl extends RowsOrderControl
{

	public function __construct()
	{
		parent::__construct();
		$this->addComponent(new RowsLeaf(), 'summary');
	}

	public function renderSummary(): void
	{
		$this['summary']->getName();
	}

}
