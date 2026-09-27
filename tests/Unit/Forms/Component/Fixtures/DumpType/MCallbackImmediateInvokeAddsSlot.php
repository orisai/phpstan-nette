<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MCallbackImmediateInvokeAddsSlot extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();

		(function (AppForm $f): void {
			$f->addText('iifeField');
		})($form);

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['iifeField']); // => Nette\Forms\Controls\TextInput
	}

}
