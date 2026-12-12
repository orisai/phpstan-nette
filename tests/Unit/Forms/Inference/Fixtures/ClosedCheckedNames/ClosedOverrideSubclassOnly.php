<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Control;

class ClosedOverrideSubclassOnly extends Control
{

	public function copied(): void
	{
		$copy = clone $this;
	}

}
