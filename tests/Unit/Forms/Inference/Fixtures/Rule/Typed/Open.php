<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

class Open extends Control
{

	public function __construct()
	{
		$this->addComponent(new UiForm(), 'form');
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
