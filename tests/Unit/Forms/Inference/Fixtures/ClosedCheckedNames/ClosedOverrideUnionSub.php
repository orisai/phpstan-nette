<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class ClosedOverrideUnionSub extends ClosedOverrideUnion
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
