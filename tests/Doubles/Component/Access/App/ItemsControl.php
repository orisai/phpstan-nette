<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class ItemsControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('count');

		return $form;
	}

}
