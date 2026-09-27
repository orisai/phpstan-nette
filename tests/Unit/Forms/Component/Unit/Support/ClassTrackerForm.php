<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Unit\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class ClassTrackerForm extends AppForm
{

	public function buildSelf(): void
	{
		$this->addHidden('id');
	}

}
