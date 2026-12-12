<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;

abstract class CheckedOverrideInterface extends Control implements CheckedOverrideHasForm
{

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

}
