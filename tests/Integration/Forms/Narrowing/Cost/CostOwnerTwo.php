<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost;

use Nette\Application\UI\Form;

final class CostOwnerTwo extends CostOwner
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('two');

		return $form;
	}

}
