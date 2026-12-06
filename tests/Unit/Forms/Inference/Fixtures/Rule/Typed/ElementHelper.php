<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

class ElementHelper
{

	public function dropAll($holders): void
	{
		foreach ($holders as $holder) {
			unset($holder['form']);
		}
	}

	public function dropFirst($holders): void
	{
		$first = $holders[0];
		$first->setParent(null);
	}

	public function dropAt($holders): void
	{
		unset($holders[0]['form']);
	}

}
