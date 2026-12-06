<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class GivesComponentToElementHelper
{

	public function give(Control $control, ElementHelper $helper): void
	{
		$helper->dropFirst($control);
	}

}
