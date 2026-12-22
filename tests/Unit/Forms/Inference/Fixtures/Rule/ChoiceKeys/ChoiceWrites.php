<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class ChoiceWrites
{

	/**
	 * @param array<int, string> $items
	 * @param 'cz'|'de' $some
	 * @param 'de'|'at' $none
	 * @param list<int|string> $list
	 * @param array<mixed> $mixed
	 */
	public function writes(
		array $items,
		int $int,
		string $string,
		string $some,
		string $none,
		array $list,
		array $mixed
	): void
	{
		$form = new AppForm();
		$form['int'] = new IntSelect('Int', $items);
		$form['int']->setDefaultValue('zz');
		$form['int']->setDefaultValue($string);
		$form['int']->setDefaultValue($int);
		$form['int']->setDefaultValue('5');
		$form['int']->setDefaultValue(null);
		$form['country'] = new CountrySelect('Country');
		$form['country']->setValue($int);
		$form['country']->setValue($some);
		$form['country']->setValue($none);
		$form['country']->setValue('cz');
		$form['code'] = new CodeSelect('Code');
		$form['code']->setValue('5');
		$form['code']->setValue(5);
		$form['code']->setValue($string);
		$form['multi'] = new IntMultiSelect('Multi');
		$form['multi']->setValue([1, 'zz']);
		$form['multi']->setValue($list);
		$form['multi']->setValue([1, 2]);
		$form['multi']->setValue($mixed);
		$form->setDefaults(['int' => 'zz', 'country' => 'cz']);
		$form['unchecked'] = (new IntSelect('Unchecked'))->checkDefaultValue(false);
		$form['unchecked']->setValue('zz');
		$form->addSelect('plain', 'Plain')->setDefaultValue('zz');
	}

}
