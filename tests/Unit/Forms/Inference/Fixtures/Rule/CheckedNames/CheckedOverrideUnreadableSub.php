<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Closure;
use Nette\Application\UI\Form as UiForm;

final class CheckedOverrideUnreadableSub extends CheckedOverrideUnreadable
{

	/** @var Closure(): UiForm */
	public Closure $make;

	protected function createComponentForm(): UiForm
	{
		return ($this->make)();
	}

}
