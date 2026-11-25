<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Form;

trait TracedBuilding
{

	public function buildInTrait(): Form
	{
		$form = new Form();
		$form->addCheckbox('fromTrait');

		return $form;
	}

}
