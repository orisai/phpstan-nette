<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Forms\Controls\TextInput;
use stdClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\Testing\assertType;

final class ResolverBailOuts
{

	public function getValuesWithControls(): void
	{
		$form = new AppForm();
		$form->addText('p');
		assertType('array{p: string}', $form->getValues('array', ['p']));
	}

	public function getValuesOfFalse(): void
	{
		$form = new AppForm();
		$form->addText('p');
		assertType('Nette\Utils\ArrayHash{p: string}', $form->getValues(false));
	}

	public function valuesOfNoContainer(stdClass $object): void
	{
		assertType('mixed', $object->values);
	}

	public function unknownFunction(): void
	{
		assertType('mixed', resolverBailOutsUnknown()->getValues());
	}

	public function storedCoalesce(?AppForm $maybe): void
	{
		$form = new AppForm();
		$form->addText('p');
		$copy = $maybe ?? $form;
		assertType('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{p: string}', $form);
	}

	public function lyingVarTag(): void
	{
		/** @var TextInput $input */
		$input = new AppForm();
		assertType('Nette\Forms\Controls\TextInput', $input);
	}

	public function handlerAssignedToAVariable(): void
	{
		$form = new AppForm();
		$form->addText('p');
		$handler = function () use ($form): void {
			assertType('Nette\Utils\ArrayHash{p: string}', $form->getValues());
		};
	}

	public function issetOfAnAppend(): void
	{
		$form = new AppForm();
		$form->addText('p');
		assertType('true', isset($form[]));
	}

	public function addedToAPlainForm(AppForm $form): void
	{
		$form->addComponent(new TextInput(), 'x');
		assertType('Nette\\Forms\\Controls\\TextInput', $form['x']);
		$form->addError('z');
		assertType('Nette\\ComponentModel\\IComponent', $form['z']);
		$form->addUnknown('y');
		assertType('Nette\\ComponentModel\\IComponent', $form['y']);
	}

}
