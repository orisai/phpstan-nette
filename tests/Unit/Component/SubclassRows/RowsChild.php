<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

final class RowsChild extends Control
{

	public function __construct()
	{
		$this->addComponent(new RowsLeaf(), 'own');
	}

}
