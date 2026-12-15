<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use DateTimeImmutable;
use Nette\Forms\Controls\BaseControl;
use Nette\Utils\ArrayHash;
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

final class MappedEdgesDto
{

	public string $name = '';

	public ?DateTimeImmutable $when = null;

	public string $hidden = '';

	public ?ArrayHash $address = null;

}

/**
 * @property-read string $name
 */
final class MappedEdgesReadOnly
{

	/**
	 * @return mixed
	 */
	public function __get(string $name)
	{
		return null;
	}

}

final class MappedEdgesOpaque
{

	public int $name = 0;

}

final class MappedEdgesControl extends BaseControl
{

}
