<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class ConstructedOnce extends Control
{

	public function __construct()
	{
		$this->addComponent(new Form(), 'form');
	}

}
