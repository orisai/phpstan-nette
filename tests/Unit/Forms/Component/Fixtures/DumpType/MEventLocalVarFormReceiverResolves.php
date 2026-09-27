<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MEventLocalVarFormReceiverChild extends BasicFormControl
{

	protected function createComponentBookingsForm(): AppForm
	{
		$form = new AppForm();
		$form->addSubmit('sendBack');

		return $form;
	}

}

interface MEventLocalVarFormReceiverFactory
{

	public function create(): MEventLocalVarFormReceiverChild;

}

final class MEventLocalVarFormReceiverResolves extends Control
{

	private MEventLocalVarFormReceiverFactory $factory;

	protected function createComponentChild(): MEventLocalVarFormReceiverChild
	{
		$service = $this->factory->create();
		$service['bookingsForm']->onSuccess[] = function (AppForm $form): void {
			dumpType($form['sendBack']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		};

		return $service;
	}

}
