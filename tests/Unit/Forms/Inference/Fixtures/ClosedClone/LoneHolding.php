<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedClone;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

class LoneHolding extends Control
{

	public function __construct()
	{
		$this['form'] = new UiForm();
	}

}
