<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MReassignTrackedFormResets extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new RawForm();
		$form->addText('x');
		$form = new AppForm();
		$form->addText('z');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{z: string}
	}

}
