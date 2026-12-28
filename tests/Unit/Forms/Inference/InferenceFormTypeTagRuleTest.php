<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormTypeTagRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_map;

/**
 * @extends InferenceRuleTest<FormTypeTagRule>
 */
final class InferenceFormTypeTagRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\\';

	private const NoBound = 'of names no bound; the grammar is @orisai-nette-form-read-type <type> [of <bound>].';

	private const ChoiceTip = 'The control reads what @orisai-nette-form-choice declares, own or inherited. Declare the keys there and drop the read type.';

	/** @return FormTypeTagRule */
	protected function getRule(): Rule
	{
		return new FormTypeTagRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
	}

	public function testAReadTypeTheChoiceTagsContradictIsReportedAtTheClass(): void
	{
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/ChoiceKeys/' . $name . '.php',
				[
					'CountrySelect',
					'AgreeingRead',
					'AgreeingMulti',
					'OpenRead',
					'ContradictingRead',
					'NotNullRead',
					'ReadWithoutKeys',
					'InheritedKeysRead',
					'ContradictingMulti',
				],
			),
			[
				[self::contradiction('InheritedKeysRead', 'string|null', 'int|null'), 8, self::ChoiceTip],
				[self::contradiction('ReadWithoutKeys', 'int|null', 'int|string|null'), 10, self::ChoiceTip],
				[self::contradiction('ContradictingMulti', 'list<string>', 'list<int>'), 11, self::ChoiceTip],
				[self::contradiction('ContradictingRead', 'int|null', "'cz'|'pl'|'sk'|null"), 11, self::ChoiceTip],
				[self::contradiction('NotNullRead', 'int', 'int|null'), 11, self::ChoiceTip],
			],
		);
	}

	public function testAMalformedBoundOfTheFreeInputIsReported(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ChoiceKeys/OpenBoundMissing.php'], [
			[
				'Malformed @orisai-nette-form-choice-open on Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\OpenBoundMissing:'
					. ' of names no bound; the grammar is @orisai-nette-form-choice-open <type> [of <bound>].',
				11,
			],
		]);
	}

	private static function contradiction(string $class, string $declared, string $read): string
	{
		return '@orisai-nette-form-read-type on Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ChoiceKeys\\' . $class
			. ' declares ' . $declared . ', but its choice tags read ' . $read . '.';
	}

	private static function malformed(string $tag, string $class, string $reason): string
	{
		return 'Malformed @orisai-nette-form-' . $tag . ' on ' . self::Namespace . $class . ': ' . $reason
			. '; the grammar is @orisai-nette-form-' . $tag . ($tag === 'choice' ? ' single|multi <keyType>.' : ' <type> [of <bound>].');
	}

	public function testAMalformedBoundIsReportedWhereWritten(): void
	{
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TypeTag/' . $name . '.php',
				[
					'BoundMissing',
					'BoundMissingInline',
					'BoundUnknown',
					'OutsideBound',
					'WriteOutsideBound',
					'NoType',
					'Bounded',
					'TypeMissing',
					'TypeUnknown',
					'ChoiceArityMissing',
					'ChoiceNoType',
					'ChoiceUnknown',
				],
			),
			[
				['Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'BoundMissingInline: ' . self::NoBound, 6],
				[
					'@orisai-nette-form-read-type on ' . self::Namespace . 'OutsideBound declares int, outside its own bound'
						. ' string.',
					8,
				],
				['Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'BoundMissing: ' . self::NoBound, 8],
				[
					'Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'NoType: array<int is no type; the'
						. ' grammar is @orisai-nette-form-read-type <type> [of <bound>].',
					8,
				],
				[
					'The bound of @orisai-nette-form-read-type on ' . self::Namespace . 'BoundUnknown names class App\Nope,'
						. ' which does not exist; write it as a fully qualified name.',
					8,
				],
				[
					'@orisai-nette-form-write-type on ' . self::Namespace . 'WriteOutsideBound declares int|string, outside'
						. ' its own bound int.',
					9,
				],
				[self::malformed('choice', 'ChoiceArityMissing', 'it names no arity with a key type'), 8],
				[self::malformed('choice', 'ChoiceNoType', 'array<int is no type'), 8],
				[
					'The key type of @orisai-nette-form-choice on ' . self::Namespace . 'ChoiceUnknown names class App\Nope,'
						. ' which does not exist; write it as a fully qualified name.',
					8,
				],
				[
					'The type of @orisai-nette-form-read-type on ' . self::Namespace . 'TypeUnknown names class App\Nope,'
						. ' which does not exist; write it as a fully qualified name.',
					8,
				],
				[self::malformed('read-type', 'TypeMissing', 'it names no type'), 9],
				[self::malformed('write-type', 'TypeMissing', 'it names no type'), 9],
			],
		);
	}

}
