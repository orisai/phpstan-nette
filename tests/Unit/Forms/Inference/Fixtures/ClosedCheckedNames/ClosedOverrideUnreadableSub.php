<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Closure;
use Nette\Application\UI\Form as UiForm;

final class ClosedOverrideUnreadableSub extends ClosedOverrideUnreadable
{

	/** @var Closure(): UiForm */
	public Closure $make;

	protected function createComponentForm(): UiForm
	{
		return ($this->make)();
	}

}
