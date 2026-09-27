<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MCallbackArrowFunctionImmediateInvoke extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();

		(fn (AppForm $f) => $f->addText('arrowField'))($form);

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['arrowField']); // => Nette\Forms\Controls\TextInput
	}

}
