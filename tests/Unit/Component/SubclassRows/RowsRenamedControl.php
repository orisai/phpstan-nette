<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

class RowsRenamedControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new RowsLeaf(), 'kept');
	}

}
