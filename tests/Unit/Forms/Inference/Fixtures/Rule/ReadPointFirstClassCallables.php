<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

// First-class callables of add calls before a read are no adds: the read of a name added on some paths only stays
// reported.
final class ReadPointFirstClassCallables extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('maybe');
		}

		$form->addText(...);
		$box = $form->addContainer(...);
		$form->addComponent(...);
		$box = $form->addContainer(...);
		$box->addText(...);
		$row = $form->addContainer(...);
		$row->addText('maybe');
		$form['maybe']->getValue();

		return $form;
	}

}
