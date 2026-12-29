<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;

/**
 * @orisai-nette-component-scope parent write|handle form
 * @orisai-nette-component-scope parent add form TextInput
 * @orisai-nette-component-scope parent read items
 */
class TaggedControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');

		return $form;
	}

	protected function createComponentItems(): ItemsControl
	{
		return new ItemsControl();
	}

}
