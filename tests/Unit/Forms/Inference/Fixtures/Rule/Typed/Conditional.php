<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class Conditional extends Control
{

	public function __construct(bool $add = true)
	{
		if ($add) {
			$this['form'] = new UiForm();
		}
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
