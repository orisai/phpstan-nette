<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;

final class FormCloneWithSubject
{

	public function run(Form $form): void
	{
		$a = clone($form);
		$b = clone($form, ['httpRequest' => null]);
		$clone = clone(...);
	}

}
