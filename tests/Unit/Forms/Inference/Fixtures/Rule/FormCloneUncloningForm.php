<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form as UiForm;

final class FormCloneUncloningForm extends UiForm
{

	public function __clone()
	{
	}

}
