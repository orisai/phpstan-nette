<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\SubmitButton;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * nette/forms 3.3: addSubmit()'s third argument is appended to the button's onClick, as `->onClick[] =` is.
 */
final class MButtonOnSubmitArgument33 extends Control
{

	protected function createComponentClickForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$form->addSubmit('save', 'Save', static function (SubmitButton $button): void {
			dumpType($button->getForm()->getValues('array')); // => array{name: string}
		});
		$form->addSubmit('named', onSubmit: static function (SubmitButton $button): void {
			dumpType($button->getForm()->getValues('array')); // => array{name: string}
		});

		return $form;
	}

}
