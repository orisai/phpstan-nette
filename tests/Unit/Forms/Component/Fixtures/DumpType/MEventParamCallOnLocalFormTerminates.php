<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

final class MEventParamCallOnLocalFormTerminates extends Control
{

	protected function createComponentCheckForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('spotNumber');
		$form->addSubmit('send');

		$form->onValidate[] = function (Form $form): void {
			dumpType($form['spotNumber']); // => Nette\Forms\Controls\TextInput
			$form->addError('taken');
		};

		return $form;
	}

}
