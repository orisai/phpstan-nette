<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class Unsetting extends Control
{

	public function __construct()
	{
		$this['form'] = new UiForm();
	}

	public function drop(): void
	{
		unset($this['form']);
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
