<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneHolding extends Control
{

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
