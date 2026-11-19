<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * nette/forms 3.2+: an upload reads one empty FileUpload unless nullable; a multi-upload reads the list once submitted
 * and one empty FileUpload (null when nullable) before.
 */
final class MFormUploads32 extends BaseFormControl
{

	public bool $flag = false;

	protected function createComponentUploads(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addUpload('single');
		$form->addUpload('singleNullable')->setNullable();
		$form->addMultiUpload('multi');
		$form->addMultiUpload('multiNullable')->setNullable();
		$maybe = $form->addMultiUpload('multiMaybeNullable');
		if ($this->flag) {
			$maybe->setNullable();
		}

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{single: Nette\Http\FileUpload, singleNullable: Nette\Http\FileUpload|null, multi: list<Nette\Http\FileUpload>|Nette\Http\FileUpload, multiNullable: list<Nette\Http\FileUpload>|null, multiMaybeNullable: list<Nette\Http\FileUpload>|Nette\Http\FileUpload|null}
		dumpType($form['multi']->getValue()); // => list<Nette\Http\FileUpload>|Nette\Http\FileUpload

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{single: Nette\Http\FileUpload, singleNullable: Nette\Http\FileUpload|null, multi: list<Nette\Http\FileUpload>, multiNullable: list<Nette\Http\FileUpload>, multiMaybeNullable: list<Nette\Http\FileUpload>}
		};

		return $form;
	}

}
