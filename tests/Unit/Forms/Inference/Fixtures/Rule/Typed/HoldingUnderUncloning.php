<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class HoldingUnderUncloning extends Control
{

	public function __construct()
	{
		$holder = new UncloningHolder();
		$holder->addComponent(new UiForm(), 'form');
		$this['holder'] = $holder;
	}

}
