<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Fixtures;

use Nette\Application\UI\Form;

trait NarrowingTemplateBuilding
{

	protected function buildInTrait(): Form
	{
		$form = new Form();
		$form->addText('fromTrait');

		return $form;
	}

}
