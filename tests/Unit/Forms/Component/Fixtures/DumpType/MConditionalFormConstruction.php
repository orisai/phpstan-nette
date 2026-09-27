<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MConditionalFormConstruction extends Control
{

	private bool $flag;

	protected function createComponentForm(): AppForm
	{
		if ($this->flag) {
			$form = new AppForm();
			$form->addText('a');
		} else {
			$form = new AppForm();
			$form->addText('b');
		}

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{a: string|null, b: string|null}
	}

}
