<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope subclass remove allowed-removed
 * @orisai-nette-component-scope subclass change allowed-changed
 */
class ReplacedOrderControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('kept');
		$form->addText('removed');
		$form->addText('other');
		$form->addText('nullable');
		$form->addText('left');
		$form->addSelect('choice', null, ['a' => 'A', 'b' => 'B']);
		$form->addInteger('narrowed');
		$inner = $form->addContainer('inner');
		$inner->addText('gone');
		$inner->addText('there');

		return $form;
	}

	protected function createComponentAllowed(): Form
	{
		$form = new Form();
		$form->addText('removed');
		$form->addText('changed');
		$form->addText('named');

		return $form;
	}

	protected function createComponentUnknown(): Form
	{
		$form = new Form();
		$form->addText('note');

		return $form;
	}

	protected function createComponentItems(): ItemsControl
	{
		return new ItemsControl();
	}

	protected function createComponentParts(): Form
	{
		$form = new Form();
		$form->addText('note');
		if ($form->isAnchored()) {
			$form->addText('sometimes');
		}

		return $form;
	}

}
