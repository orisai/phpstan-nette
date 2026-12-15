<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class MappedTypeEdges
{

	public function afterHasErrors(): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addText('when');
		$form->addText('hidden')->setOmitted();
		$address = $form->addContainer('address');
		$address->addText('city');
		if ($form->hasErrors()) {
			return;
		}

		$form->getValues(MappedEdgesDto::class);
	}

	public function readOnlyProperty(): void
	{
		$form = new AppForm();
		$form->addText('name');
		if ($form->hasErrors()) {
			return;
		}

		$form->getValues(MappedEdgesReadOnly::class);
	}

	public function opaqueField(): void
	{
		$form = new AppForm();
		$form->addComponent(new MappedEdgesControl(), 'name');
		if ($form->hasErrors()) {
			return;
		}

		$form->getValues(MappedEdgesOpaque::class);
	}

}
