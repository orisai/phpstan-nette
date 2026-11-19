<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class MappedTypeEnum extends Control
{

	protected function createComponentCases(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addSelect('kind', null, ['a' => 'A', 'b' => 'B'])->setRequired();
		$form->addSelect('number', null, [1 => 'One', 2 => 'Two']);

		return $form;
	}

	protected function createComponentOutside(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addSelect('kind', null, ['a' => 'A', 'c' => 'C'])->setRequired();
		$form->addText('number');

		return $form;
	}

	public function cases(): void
	{
		$this['cases']->getValues(MappedDtoEnum::class);
		$this['cases']->getValues(MappedDtoEnumConstructor::class);
	}

	public function outside(): void
	{
		$this['outside']->getValues(MappedDtoEnum::class);
	}

}
