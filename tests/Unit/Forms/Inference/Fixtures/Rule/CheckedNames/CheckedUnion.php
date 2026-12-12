<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class CheckedUnion extends Control
{

	public bool $plain = false;

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm()
	{
		return $this->plain ? new TextInput() : new UiForm();
	}

}
