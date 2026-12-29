<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;

final class OverridingOrderControl extends OrderControl
{

	protected function createComponentForm(): Form
	{
		$form = parent::createComponentForm();
		$form->addText('mine')->setRequired();
		$form['note']->setRequired();
		unset($form['note']);

		return $form;
	}

}
