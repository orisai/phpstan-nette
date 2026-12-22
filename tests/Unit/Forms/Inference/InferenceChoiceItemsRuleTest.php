<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\ChoiceItemsRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<ChoiceItemsRule>
 */
final class InferenceChoiceItemsRuleTest extends InferenceRuleTest
{

	private const Tip = 'The control reads the keys its tag declares. Change the items, or declare their keys in the tag.';

	/** @return ChoiceItemsRule */
	protected function getRule(): Rule
	{
		return new ChoiceItemsRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
	}

	public function testItemsWithKeysTheTagDoesNotTakeAreReported(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ChoiceKeys/ChoiceItems.php'], [
			[self::items('IntSelect', "have key 'zz'", 'int'), 30, self::Tip],
			[self::items('IntSelect', 'may have keys string', 'int'), 32, self::Tip],
			[self::items('IntSelect', "have key 'at'|'de'", 'int'), 34, self::Tip],
			[self::items('IntSelect', 'may have keys int|string', 'int'), 35, self::Tip],
			[self::items('IntSelect', "may have keys 1|'zz'", 'int'), 37, self::Tip],
			[self::items('IntSelect', 'may have keys string', 'int'), 39, self::Tip],
			[self::items('IntSelect', "have key 'One'", 'int'), 41, self::Tip],
			[self::items('CountrySelect', "have key 'de'", "'cz'|'pl'|'sk'"), 44, self::Tip],
			[self::items('CountrySelect', 'may have keys string', "'cz'|'pl'|'sk'"), 46, self::Tip],
			[self::items('CountrySelect', 'may have keys int', "'cz'|'pl'|'sk'"), 47, self::Tip],
			[self::items('IntMultiSelect', "have key 'zz'", 'int'), 49, self::Tip],
			[self::items('ItemsInConstructor', "have key 'zz'", 'int'), 59, self::Tip],
		]);
	}

	private static function items(string $class, string $keys, string $domain): string
	{
		return 'Items of Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\\' . $class . ' ' . $keys
			. ', its @orisai-nette-form-choice takes ' . $domain . '.';
	}

}
