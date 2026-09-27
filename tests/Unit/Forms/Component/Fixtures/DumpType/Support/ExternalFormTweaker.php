<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class ExternalFormTweaker
{

	public function tweak(AppForm $form): void
	{
		$form->addText('fromTweaker');
	}

}
