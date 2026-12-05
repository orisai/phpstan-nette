<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class Removing extends Control
{

	public function __construct()
	{
		$this['form'] = new UiForm();
	}

	public function drop(): void
	{
		$this->removeComponent($this['form']);
	}

	public function copy(): self
	{
		return clone $this;
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
