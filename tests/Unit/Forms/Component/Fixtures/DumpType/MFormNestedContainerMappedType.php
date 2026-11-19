<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto;
use function PHPStan\dumpType;

/**
 * A nested container's own setMappedType(): the crate and the array views both hold its object, since Nette passes
 * the child no return type of its own when the parent is a crate (getUntrustedValues()).
 */
final class MFormNestedContainerMappedType extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('title');
		$person = $form->addContainer('person');
		$person->setMappedType(MappedFormDto::class);
		$person->addText('name');
		$person->addInteger('age');
		$plain = $form->addContainer('plain');
		$plain->addText('note');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{title: string, person: Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto, plain: Nette\Utils\ArrayHash{note: string}}
		dumpType($this['form']->getValues('array')); // => array{title: string, person: Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto, plain: array{note: string}}
		dumpType($this['form']->getValues()->person); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MappedFormDto
	}

}
