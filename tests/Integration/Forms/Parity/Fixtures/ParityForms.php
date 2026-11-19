<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Closure;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;

final class ParityForms
{

	/**
	 * @return array{getValues: object, getValuesNull: object, getUntrustedValues: object, getUntrustedValuesNull: object}
	 */
	public static function mappedValues(): array
	{
		$form = new Form();
		$form->setMappedType(ParityValuesDto::class);
		$form->addText('name');

		return [
			'getValues' => $form->getValues(),
			'getValuesNull' => $form->getValues(null),
			'getUntrustedValues' => $form->getUntrustedValues(),
			'getUntrustedValuesNull' => $form->getUntrustedValues(null),
		];
	}

	/**
	 * @return array{object: object, array: array<mixed>}
	 */
	public static function nestedMappedContainer(): array
	{
		$form = new Form();
		$form->addText('title');
		$person = $form->addContainer('person');
		$person->setMappedType(ParityValuesDto::class);
		$person->addText('name');

		return ['object' => $form->getValues(), 'array' => $form->getValues('array')];
	}

	public static function submitWithHandler(Closure $handler): SubmitButton
	{
		return (new Form())->addSubmit('save', 'Save', $handler);
	}

	/**
	 * @return list<object>
	 */
	public static function componentTree(): array
	{
		$form = new Form();
		$form->addText('name');
		$form->addContainer('address')->addCheckbox('primary');

		return $form->getComponentTree();
	}

	public static function enumCases(): object
	{
		$form = new Form();
		$form->addSelect('kind', null, ['a' => 'A', 'b' => 'B'])->setDefaultValue('a');
		$form->addSelect('number', null, [1 => 'One', 2 => 'Two'])->setDefaultValue(2);

		return $form->getValues(ParityEnumDto::class);
	}

	public static function enumOutsideTheCases(): object
	{
		$form = new Form();
		$form->addText('kind')->setDefaultValue('c');

		return $form->getValues(ParityEnumDto::class);
	}

}
