<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Unit\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class MaskedNameFixture
{

	public function build(): void
	{
		$form = new AppForm();
		$known = 'kv';
		$form->addText($known);
	}

}
