<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\Control;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

class FormFactory
{

	public function create(): AppForm
	{
		return new AppForm();
	}

}
