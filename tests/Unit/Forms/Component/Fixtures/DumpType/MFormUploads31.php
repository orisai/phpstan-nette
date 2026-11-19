<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * nette/forms 3.1: an upload and a multi-upload read null until a submission loads them.
 */
final class MFormUploads31 extends BasicFormControl
{

	protected function createComponentUploads(): AppForm
	{
		$form = new AppForm();
		$form->addUpload('single');
		$form->addMultiUpload('multi');

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{single: Nette\Http\FileUpload|null, multi: list<Nette\Http\FileUpload>|null}
		dumpType($form['single']->getValue()); // => Nette\Http\FileUpload|null
		dumpType($form['multi']->getValue()); // => list<Nette\Http\FileUpload>|null

		$form->onSuccess[] = function (AppForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{single: Nette\Http\FileUpload, multi: list<Nette\Http\FileUpload>}
		};

		return $form;
	}

}
