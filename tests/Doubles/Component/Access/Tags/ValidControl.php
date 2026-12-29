<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope parent write|handle form
 * @orisai-nette-component-scope subclass|parent add form-note \Nette\Forms\Controls\TextInput
 * @orisai-nette-component-scope anyone read form
 */
final class ValidControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('email');

		return $form;
	}

	protected function createComponentInner(): InnerControl
	{
		return new InnerControl();
	}

}
