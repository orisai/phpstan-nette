<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

trait RemovalHelper
{

	public function drop(Holding $holding): void
	{
		unset($holding['form']);
	}

}
