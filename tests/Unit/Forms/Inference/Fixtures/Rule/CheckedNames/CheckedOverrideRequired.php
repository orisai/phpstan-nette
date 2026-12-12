<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;

abstract class CheckedOverrideRequired extends Control
{

	use CheckedOverrideRequiredFactory;

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

}
