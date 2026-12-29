<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/**
 * @orisai-nette-component-scope subclass add|remove|change form
 */
class SubclassLineControl extends Control
{

	public function values(): void
	{
		dumpType($this['form']->getValues('array')); // => array{note: string}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note')->setRequired();

		return $form;
	}

}
