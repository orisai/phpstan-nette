<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;

final class CheckedOverrideSubclassOnlyForm extends CheckedOverrideSubclassOnly
{

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
