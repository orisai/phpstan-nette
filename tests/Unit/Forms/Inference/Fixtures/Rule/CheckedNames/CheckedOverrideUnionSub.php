<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class CheckedOverrideUnionSub extends CheckedOverrideUnion
{

	public bool $plain = false;

	/**
	 * @return UiForm|TextInput
	 */
	protected function createComponentForm()
	{
		return $this->plain ? new TextInput() : new UiForm();
	}

}
