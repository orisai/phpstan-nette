<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use stdClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class FormValues
{

	public function dump(): void
	{
		$form = new AppForm();
		$form->addText('name');
		$address = $form->addContainer('address');
		$address->addText('city');
		$address->addText('zip');
		dumpFormValues($form);
	}

	public function matches(): void
	{
		$form = new AppForm();
		$form->addText('name');
		assertFormValues($form, 'Nette\Utils\ArrayHash{name: string}');
	}

	public function mismatches(): void
	{
		$form = new AppForm();
		$form->addText('name');
		assertFormValues($form, 'Nette\Utils\ArrayHash{}');
	}

	public function button(): void
	{
		$form = new AppForm();
		$form->addButton('act', 'Go');
		assertFormValues($form, 'Nette\Utils\ArrayHash{act: string|null}');
	}

	public function mapped(string $dynamic): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->setMappedType(stdClass::class);
		assertFormValues($form, 'Nette\Utils\ArrayHash{}');
		assertFormValues($form, $dynamic);
	}
}
