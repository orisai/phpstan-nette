<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class RemovesWithEvidence
{

	public function replace($parent, Control $control): void
	{
		unset($parent['form']);
	}

}
