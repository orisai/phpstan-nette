<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

final class FormCloneOneLine
{

	public function own(FormCloneOneLineOwnForm $own): void
	{
		$a = clone $own;
	}

	public function fromATrait(FormCloneOneLineTraitForm $form): void
	{
		$a = clone $form;
	}

}
