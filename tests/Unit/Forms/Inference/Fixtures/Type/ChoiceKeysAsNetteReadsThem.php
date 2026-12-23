<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Forms\Container;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function array_combine;
use function array_flip;
use function PHPStan\Testing\assertType;
use function rand;

/**
 * Run by ChoiceKeysRuntimeParityTest: what each control reads once validated is of the type asserted here.
 */
final class ChoiceKeysAsNetteReadsThem
{

	public const TYPES = [
		'emptyKey' => 'int|string',
		'emptyKeyOptional' => 'int|string|null',
		'emptyKeyOnly' => "''",
		'emptyKeyRadio' => "1|''",
		'prompt' => "1|''",
		'zero' => '0',
		'numeric' => "5|'05'",
		'boolean' => 'int|string',
		'valuesAsKeys' => "1|'x'",
		'typedValuesAsKeys' => 'int|string',
		'groups' => "1|'b'|'c'",
		'groupsOfAConstant' => "1|'b'|'c'",
		'groupsOfALiteral' => 'int|string',
		'arraysOfARadioList' => "'c'|'g'",
		'arraysOfACheckboxList' => "non-empty-list<'c'|'g'>",
		'combined' => "5|'a'",
		'flipped' => "5|'a'",
		'property' => 'int|string',
		'disabledItems' => '5|6',
		'unchecked' => '5|null',
		'setAgain' => "'n'",
		'setInAHelper' => 'int|string',
		'setOnSomePaths' => "1|'n'",
		'setOnOneOfTwo' => "1|'n'",
		'setOnTheOther' => "2|'n'",
		'multi' => 'non-empty-list<int|string>',
		'multiOptional' => 'list<int>',
		'withoutItems' => 'int|string|null',
	];

	private const GROUPS = ['g' => [1 => 'One', 'b' => 'Bee'], 'c' => 'See'];

	/** @var array<int|string, string> */
	private array $property = [5 => 'Five', 'a' => 'A'];

	public function build(Form $form, bool $replaced): void
	{
		// @phpstan-ignore array.invalidKey
		$form->addSelect('emptyKey', null, [null => null] + $this->numbered())->setRequired();
		$form->addSelect('emptyKeyOptional', null, ['' => null] + $this->numbered());
		$form->addSelect('emptyKeyOnly', null, ['' => 'None'])->setRequired();
		$form->addRadioList('emptyKeyRadio', null, ['' => 'None', 1 => 'One'])->setRequired();
		$form->addSelect('prompt', null, ['' => 'None', 1 => 'One'])->setPrompt('Choose')->setRequired();
		$form->addSelect('zero', null, ['0' => 'Zero'])->setRequired();
		$form->addSelect('numeric', null, ['5' => 'Five', '05' => 'Zero five'])->setRequired();
		$form->addSelect('boolean', null, [true => 'Yes', false => 'No'])->setRequired();
		$form->addSelect('valuesAsKeys')->setItems(['1', 'x'], false)->setRequired();
		$form->addSelect('typedValuesAsKeys')->setItems($this->codes(), false)->setRequired();
		$groups = ['g' => [1 => 'One', 'b' => 'Bee'], 'c' => 'See'];
		$form->addSelect('groups', null, $groups)->setRequired();
		$form->addSelect('groupsOfAConstant', null, self::GROUPS)->setRequired();
		$form->addSelect('groupsOfALiteral', null, ['g' => [1 => 'One']])->setRequired();
		$form->addRadioList('arraysOfARadioList', null, self::GROUPS)->setRequired();
		$form->addCheckboxList('arraysOfACheckboxList', null, $groups)->setRequired();
		$form->addSelect('combined', null, array_combine(['5', 'a'], ['Five', 'A']))->setRequired();
		$form->addSelect('flipped', null, array_flip(['5', 'a']))->setRequired();
		$form->addSelect('property', null, $this->property)->setRequired();
		$form->addSelect('disabledItems', null, [5 => 'Five', 6 => 'Six'])->setDisabled([6])->setRequired();
		$form->addSelect('unchecked', null, [5 => 'Five'])->checkDefaultValue(false)->setDefaultValue('zz');
		$form->addSelect('setAgain', null, [1 => 'One'])->setItems(['n' => 'New'])->setRequired();
		$form->addSelect('setInAHelper', null, ['old' => 'Old'])->setRequired();
		$this->fill($form);
		$paths = $form->addSelect('setOnSomePaths', null, [1 => 'One'])->setRequired();
		if ($replaced) {
			$paths->setItems(['n' => 'New']);
		}

		$one = $form->addSelect('setOnOneOfTwo', null, [1 => 'One'])->setRequired();
		$other = $form->addSelect('setOnTheOther', null, [2 => 'Two'])->setRequired();
		$either = $replaced ? $one : $other;
		$either->setItems(['n' => 'New']);
		$form->addMultiSelect('multi', null, ['' => 'None'] + $this->numbered())->setRequired();
		$form->addMultiSelect('multiOptional', null, $this->numbered());
		$form->addSelect('withoutItems');
	}

	public function read(): void
	{
		$form = new AppForm();
		$this->build($form, rand(0, 1) === 1);
		$form->onSuccess[] = static function (AppForm $form): void {
			$values = $form->getValues('array');
			assertType(self::TYPES['emptyKey'], $values['emptyKey']);
			assertType(self::TYPES['emptyKeyOptional'], $values['emptyKeyOptional']);
			assertType(self::TYPES['emptyKeyOnly'], $values['emptyKeyOnly']);
			assertType(self::TYPES['emptyKeyRadio'], $values['emptyKeyRadio']);
			assertType(self::TYPES['prompt'], $values['prompt']);
			assertType(self::TYPES['zero'], $values['zero']);
			assertType(self::TYPES['numeric'], $values['numeric']);
			assertType(self::TYPES['boolean'], $values['boolean']);
			assertType(self::TYPES['valuesAsKeys'], $values['valuesAsKeys']);
			assertType(self::TYPES['typedValuesAsKeys'], $values['typedValuesAsKeys']);
			assertType(self::TYPES['groups'], $values['groups']);
			assertType(self::TYPES['groupsOfAConstant'], $values['groupsOfAConstant']);
			assertType(self::TYPES['groupsOfALiteral'], $values['groupsOfALiteral']);
			assertType(self::TYPES['arraysOfARadioList'], $values['arraysOfARadioList']);
			assertType(self::TYPES['arraysOfACheckboxList'], $values['arraysOfACheckboxList']);
			assertType(self::TYPES['combined'], $values['combined']);
			assertType(self::TYPES['flipped'], $values['flipped']);
			assertType(self::TYPES['property'], $values['property']);
			assertType(self::TYPES['disabledItems'], $values['disabledItems']);
			assertType(self::TYPES['unchecked'], $values['unchecked']);
			assertType(self::TYPES['setAgain'], $values['setAgain']);
			assertType(self::TYPES['setInAHelper'], $values['setInAHelper']);
			assertType(self::TYPES['setOnSomePaths'], $values['setOnSomePaths']);
			assertType(self::TYPES['setOnOneOfTwo'], $values['setOnOneOfTwo']);
			assertType(self::TYPES['setOnTheOther'], $values['setOnTheOther']);
			assertType(self::TYPES['multi'], $values['multi']);
			assertType(self::TYPES['multiOptional'], $values['multiOptional']);
			assertType(self::TYPES['withoutItems'], $values['withoutItems']);
		};
	}

	/** A row of a dynamic container and a nested container read the keys as the form does */
	public function rows(): void
	{
		$form = new AppForm();
		$add = function (Container $row): void {
			// @phpstan-ignore array.invalidKey
			$row->addSelect('question', null, [null => null] + $this->numbered())->setRequired();
			$row->addMultiSelect('answers');
		};
		$form->addDynamic('questions', function (FormContainer $row): void {
			// @phpstan-ignore array.invalidKey
			$row->addSelect('question', null, [null => null] + $this->numbered())->setRequired();
			$row->addMultiSelect('answers');
		});
		$add($form->addContainer('nested'));
		$form->onSuccess[] = static function (AppForm $form): void {
			$values = $form->getValues('array');
			foreach ($values['questions'] as $row) {
				assertType('int|string', $row['question']);
				assertType('int', (int) $row['question']);
				assertType('list<int|string>', $row['answers']);
			}

			assertType('int|string', $values['nested']['question']);
		};
	}

	private function fill(Form $form): void
	{
		$items = $this->numbered();
		$form['setInAHelper']->setItems(['' => null] + $items);
	}

	/**
	 * @return array<int, string>
	 */
	private function numbered(): array
	{
		return [5 => 'Five'];
	}

	/**
	 * @return list<string>
	 */
	private function codes(): array
	{
		return ['1', 'x'];
	}

}
