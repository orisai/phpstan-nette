<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;

class CheckedOverrideSubclassOnly extends Control
{

	public function copied(): void
	{
		$copy = clone $this;
	}

}
