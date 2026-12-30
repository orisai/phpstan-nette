<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes\Fixtures;

use Nette\Application\UI\Control;

final class FormControl extends Control
{

	protected function createComponentEdit(): DetachedForm
	{
		$form = new DetachedForm();
		$form->setAction('/');
		$form->addText('name');
		$form->addContainer('address')->addText('street');

		return $form;
	}

	protected function createComponentOther(): DetachedForm
	{
		$form = new DetachedForm();
		$form->setAction('/');
		$form->addText('title');

		return $form;
	}

}
