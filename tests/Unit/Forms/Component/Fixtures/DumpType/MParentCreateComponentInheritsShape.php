<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class MParentCreateComponentInheritsShapeBase extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('parentField');

		return $form;
	}

}

final class MParentCreateComponentInheritsShape extends MParentCreateComponentInheritsShapeBase
{

	protected function createComponentForm(): AppForm
	{
		$form = parent::createComponentForm();
		$form->addText('childField');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['childField']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['parentField']); // => Nette\Forms\Controls\TextInput
	}

}
