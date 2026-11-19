<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto;
use function PHPStan\dumpType;

/**
 * nette/forms 3.2 and newer: getUntrustedValues() defaults its return type to null and applies the mapped type.
 */
final class MFormSetMappedTypeUntrusted32 extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->setMappedType(MappedFormDto::class);
		$form->addText('name');
		$form->addInteger('age');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getUntrustedValues()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto
		dumpType($this['form']->getUntrustedValues(null)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto
	}

}
