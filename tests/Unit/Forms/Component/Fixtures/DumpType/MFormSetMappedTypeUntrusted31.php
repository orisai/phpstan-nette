<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto;
use function PHPStan\dumpType;

/**
 * nette/forms 3.1: getUntrustedValues() defaults its return type to ArrayHash and ignores the mapped type.
 */
final class MFormSetMappedTypeUntrusted31 extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->setMappedType(MappedFormDto::class);
		$form->addText('name');
		$form->addInteger('age');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getUntrustedValues()); // => Nette\Utils\ArrayHash{name: string, age: int|string|null}
		dumpType($this['form']->getUntrustedValues(null)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto
	}

}
