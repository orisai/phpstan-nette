<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Control;

abstract class ClosedOverrideRequired extends Control
{

	use ClosedOverrideRequiredFactory;

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

}
