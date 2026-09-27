<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MEventLocalFormReceiverResolves extends Control
{

	protected function createComponentEditForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('localReceiverField');
		$form->onSuccess[] = [$this, 'handleEdit'];

		return $form;
	}

	public function handleEdit(AppForm $form): void
	{
		dumpType($form['localReceiverField']); // => Nette\Forms\Controls\TextInput
	}

}
