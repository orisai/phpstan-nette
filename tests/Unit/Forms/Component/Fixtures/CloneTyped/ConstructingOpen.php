<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\CloneTyped;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

class ConstructingOpen extends Control
{

	public function __construct()
	{
		$this->addComponent(new UiForm(), 'form');
	}

}
