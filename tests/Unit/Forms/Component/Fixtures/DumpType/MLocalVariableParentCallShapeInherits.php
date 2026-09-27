<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class MLocalVariableParentCallBase extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('parentLocal');

		return $form;
	}

}

final class MLocalVariableParentCallShapeInherits extends MLocalVariableParentCallBase
{

	protected function createComponentForm(): AppForm
	{
		$form = parent::createComponentForm();
		$form->addText('childLocal');

		dumpType($form['parentLocal']); // => Nette\Forms\Controls\TextInput

		return $form;
	}

}
