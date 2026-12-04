<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;

final class FormClonePlainControl extends Control
{

	protected function createComponentChild(): FormClonePlainControl
	{
		return new FormClonePlainControl();
	}

}
