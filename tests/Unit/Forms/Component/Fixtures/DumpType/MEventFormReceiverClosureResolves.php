<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MEventFormReceiverClosureChild extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSubmit('sendBack');

		return $form;
	}

}

final class MEventFormReceiverClosureResolves extends Control
{

	private MEventFormReceiverClosureChild $child;

	protected function createComponentChild(): MEventFormReceiverClosureChild
	{
		$service = $this->child;
		$service['form']->onSuccess[] = function (AppForm $form): void {
			dumpType($form['sendBack']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		};

		return $service;
	}

}
