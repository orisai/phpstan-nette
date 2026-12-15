<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use LogicException;
use Nette\Application\UI\Control;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * A click handler written as a first-class callable of the control's own method is read like the method's body.
 */
final class HandlerEndsFirstClassCallable extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('name')->setRequired();
		$form->addSubmit('save');
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = $this->cancelled(...);
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{name: non-empty-string}
		};

		return $form;
	}

	public function cancelled(): never
	{
		throw new LogicException();
	}

}
