<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys;

final class ChoiceItems
{

	/**
	 * @param array<string, string> $byString
	 * @param array<int, string> $byInt
	 * @param non-empty-array<'de'|'at', string> $foreign
	 * @param array<int|string, string> $any
	 * @param array<mixed> $mixed
	 * @param array{1: string, zz?: string} $optional
	 * @param array<string, array<int, string>> $groups
	 * @param array<string, array<string, string>> $foreignGroups
	 */
	public function items(
		array $byString,
		array $byInt,
		array $foreign,
		array $any,
		array $mixed,
		array $optional,
		array $groups,
		array $foreignGroups
	): void
	{
		$int = new IntSelect('Int');
		$int->setItems([1 => 'One', 'zz' => 'Other']);
		$int->setItems([1 => 'One', '2' => 'Two']);
		$int->setItems($byString);
		$int->setItems($byInt);
		$int->setItems($foreign);
		$int->setItems($any);
		$int->setItems($mixed);
		$int->setItems($optional);
		$int->setItems($groups);
		$int->setItems($foreignGroups);
		$int->setItems(['One', 'Two']);
		$int->setItems(['One', 'Two'], false);
		$int->setItems([1, 2], false);
		$int->setItems([]);
		$country = new CountrySelect('Country', ['cz' => 'Czechia', 'de' => 'Germany']);
		$country->setItems(['cz' => 'Czechia']);
		$country->setItems($byString);
		$country->setItems($byInt);
		(new ReadWithoutKeys('Any'))->setItems($byString);
		new IntMultiSelect('Multi', ['zz' => 'Other']);
	}

}

final class ItemsInConstructor extends IntSelect
{

	public function __construct()
	{
		parent::__construct('Int', ['zz' => 'Other']);
	}

}
