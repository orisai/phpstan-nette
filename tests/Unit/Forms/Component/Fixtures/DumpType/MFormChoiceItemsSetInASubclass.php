<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

class MFormChoiceItemsSetInASubclass extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('size', 'Size', [1 => 'One']);

		return $form;
	}

}

final class MFormChoiceItemsSetInASubclassChild extends MFormChoiceItemsSetInASubclass
{

	protected function createComponentForm(): AppForm
	{
		$form = parent::createComponentForm();
		$form['size']->setItems(['a' => 'A']);

		return $form;
	}

	public function read(): void
	{
		dumpType($this['form']->getValues('array')); // => array{size: 'a'|null}
	}

}
