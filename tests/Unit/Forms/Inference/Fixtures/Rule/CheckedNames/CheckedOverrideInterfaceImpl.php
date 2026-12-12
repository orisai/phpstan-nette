<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;

final class CheckedOverrideInterfaceImpl extends CheckedOverrideInterface
{

	public function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
