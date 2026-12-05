<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class Handing extends Control
{

	public function __construct(Listener $listener)
	{
		$listener->created($this);
		$this['form'] = new UiForm();
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
