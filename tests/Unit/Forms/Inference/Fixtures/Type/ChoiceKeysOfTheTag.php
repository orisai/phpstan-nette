<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\ContradictingRead;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\CountrySelect;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\IntMultiSelect;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\IntSelect;
use function PHPStan\Testing\assertType;

final class ChoiceKeysOfTheTag
{

	/**
	 * @param array<string, string> $byString
	 * @param array<int, string> $byInt
	 * @param array<int|string, string> $any
	 * @param array<string, array<int, string>> $groups
	 * @param array<mixed> $mixed
	 */
	public function items(array $byString, array $byInt, array $any, array $groups, array $mixed, bool $flag): void
	{
		$form = new AppForm();
		$form->addSelect('string', 'String', $byString);
		assertType('string|null', $form['string']->getValue());
		$form->addSelect('groups', 'Groups', $groups);
		assertType('int|null', $form['groups']->getValue());
		$form->addSelect('mixed', 'Mixed', $mixed);
		assertType('int|string|null', $form['mixed']->getValue());
		$form->addSelect('later', 'Later')->setItems($byInt);
		assertType('int|null', $form['later']->getValue());
		$form->addSelect('either', 'Either')->setItems($flag ? $byInt : $byString);
		assertType('int|string|null', $form['either']->getValue());
		$form->addMultiSelect('multi', 'Multi', $byInt);
		assertType('list<int>', $form['multi']->getValue());
		$form->addSelect('values', 'Values')->setItems($mixed, false);
		assertType('int|string|null', $form['values']->getValue());
		$form['int'] = new IntSelect('Int', $any);
		assertType('int|null', $form['int']->getValue());
		$form['country'] = new CountrySelect('Country', $byString);
		assertType("'cz'|'pl'|'sk'|null", $form['country']->getValue());
		$form['foreign'] = new CountrySelect('Foreign', $byInt);
		assertType("'cz'|'pl'|'sk'|null", $form['foreign']->getValue());
	}

	/** The choice tag carries the keys, a read type of the class is not a second source */
	public function readTypeOfTheClass(): void
	{
		$form = new AppForm();
		$form['read'] = new ContradictingRead('Read');
		assertType("'cz'|'pl'|'sk'|null", $form['read']->getValue());
		$form['multi'] = new IntMultiSelect('Multi');
		assertType('list<int>', $form['multi']->getValue());
	}

}
