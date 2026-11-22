<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormValuesMappedTypeRule;
use PHPStan\Php\PhpVersion;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_merge;

/**
 * @extends InferenceRuleTest<FormValuesMappedTypeRule>
 */
final class InferenceMappedTypeRuleTest extends InferenceRuleTest
{

	private const UNVALIDATED_TIP = 'Outside a validated context Nette does not convert the value and an empty one stays as it is, so the typed write throws TypeError. Take the values as an array or ArrayHash instead (getValues(\'array\'), getValues()).';

	/** @return FormValuesMappedTypeRule */
	protected function getRule(): Rule
	{
		return new FormValuesMappedTypeRule(
			TestGuard::of(self::getContainer()),
			true,
			self::createReflectionProvider(),
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	/**
	 * A field with no matching property is written as a dynamic property — allowed (so not
	 * reported) below PHP 8.2, deprecated/forbidden from 8.2 on. These expectations therefore
	 * hold only at the analysed phpVersion >= 8.2.
	 *
	 * @param list<array{string, int}> $errors
	 * @return list<array{string, int}>
	 */
	private function whenDynamicPropertiesForbidden(array $errors): array
	{
		return self::getContainer()->getByType(PhpVersion::class)->getVersionId() >= 80200 ? $errors : [];
	}

	public function testMappedTypeWrite(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedType.php'],
			array_merge(
				$this->whenDynamicPropertiesForbidden([
					[
						'Form field age has no matching property on mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoMissingProperty.',
						27,
					],
				]),
				[
					[
						'Mapping form values to Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoGood may fail here: field age has value type int|string|null, which is not accepted by property age (int|null).',
						22,
						self::UNVALIDATED_TIP,
					],
					[
						'Form field age maps to non-public property Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoNonPublic::$age, which Nette cannot write to.',
						32,
					],
					[
						'Form field age has value type int|null, which is not accepted by property age of mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoBadType (string).',
						37,
					],
					[
						'Form values cannot be mapped to Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoAbstract.',
						42,
						'It is not instantiable.',
					],
					[
						'Mapping form values to Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoConstructor may fail here: field age has value type int|string|null, which is not accepted by constructor parameter age (int|null).',
						47,
						self::UNVALIDATED_TIP,
					],
					[
						'Form field age has no matching constructor parameter on mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoConstructorMissingParam (it would be passed as an unknown named argument).',
						52,
					],
					[
						'Mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoConstructorMissingParam requires constructor parameter $missing, but the form has no matching field.',
						52,
					],
					[
						'Mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoUninitializedRequired has typed property $missing with no default, but the form has no matching field.',
						58,
						'The property is left uninitialized.',
					],
					[
						'Mapping form values to Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoUninitializedRequired may fail here: field age has value type int|string|null, which is not accepted by property age (int|null).',
						58,
						self::UNVALIDATED_TIP,
					],
				],
			),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testBackedEnumTargetsAreConverted(): void
	{
		$dto = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoEnum';
		$constructorDto = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoEnumConstructor';
		$kind = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedEnumKind';
		$number = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedEnumNumber';
		$converted = InstalledVersionsGuard::satisfies('nette/forms', '>=3.2.4');

		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypeEnum.php'],
			array_merge(
				$converted ? [] : [
					["Form field kind has value type 'a'|'b', which is not accepted by property kind of mapped type $dto ($kind|null).", 31],
					["Form field number has value type 1|2|null, which is not accepted by property number of mapped type $dto ($number|null).", 31],
				],
				$converted ? [
					["Mapping form values to $constructorDto may fail here: field kind has value type $kind|null, which is not accepted by constructor parameter kind ($kind).", 32, self::UNVALIDATED_TIP],
				] : [
					["Form field kind has value type 'a'|'b', which is not accepted by constructor parameter kind of mapped type $constructorDto ($kind).", 32],
				],
				$converted ? [] : [
					["Form field number has value type 1|2|null, which is not accepted by constructor parameter number of mapped type $constructorDto ($number|null).", 32],
				],
				[
					["Form field kind has value type 'a'|'c', which is not accepted by property kind of mapped type $dto ($kind|null).", 37],
					["Form field number has value type string, which is not accepted by property number of mapped type $dto ($number|null).", 37],
				],
			),
		);
	}

	public function testNestedMappedTypeWrite(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypeNested.php'],
			array_merge(
				$this->whenDynamicPropertiesForbidden([
					[
						'Form field city has no matching property on mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\NestedAddressBadField.',
						29,
					],
				]),
				[
					[
						'Form container address is a composite value, which cannot be written into scalar property address of mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\NestedOuterScalar (string).',
						34,
					],
				],
			),
		);
	}

	public function testReplicatorMappedTypeWrite(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypeReplicator.php'],
			[
				[
					'Form replicator items is a composite value, which cannot be written into scalar property items of mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\NestedReplicatorScalar (string).',
					29,
				],
			],
		);
	}

	public function testWriteCheckUsesPhpdocType(): void
	{
		// The DTO property is `string` natively but `/** @var non-empty-string */`.
		// A plain `string` field (possibly empty) does not fit that contract, so the
		// rule reports it against the phpdoc-narrowed type, not just the native one.
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypePhpdoc.php'],
			[
				[
					'Form field name has value type string, which the PHPDoc type of property name of mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoPhpdocNarrow (non-empty-string) does not allow.',
					22,
					'Nette checks only the native type string: the mapped object would hold a value its PHPDoc type forbids.',
				],
				[
					'Mapping form values to Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\MappedDtoPhpdocNarrow may fail here: field age has value type int|string|null, which is not accepted by property age (int|null).',
					22,
					self::UNVALIDATED_TIP,
				],
			],
		);
	}

	public function testReplicatorItemMappedType(): void
	{
		// Each replica self-maps via $row->setMappedType(): the rule recurses into
		// the item DTO. rowsGood items fit RowItemGood; rowsBad items do not fit
		// RowItemBad (no `label` property, and a required `count` left unmapped).
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypeReplicatorItem.php'],
			array_merge(
				$this->whenDynamicPropertiesForbidden([
					[
						'Form field label has no matching property on mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\RowItemBad.',
						29,
					],
				]),
				[
					[
						'Mapped type Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\RowItemBad has typed property $count with no default, but the form has no matching field.',
						29,
						'The property is left uninitialized.',
					],
				],
			),
		);
	}

	public function testTheMappingIsCheckedInTheContextItRunsIn(): void
	{
		$ns = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\\';
		$unvalidated = self::UNVALIDATED_TIP;
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/MappedTypeContexts.php'],
			[
				["Mapping form values to {$ns}MappedDtoInt may fail here: field n has value type int|string|null, which is not accepted by property n (int).", 15, $unvalidated],
				["Mapping form values to {$ns}MappedDtoInt may fail here: field n has value type int|string|null, which is not accepted by property n (int).", 18, $unvalidated],
				["Mapping form values to {$ns}MappedDtoInt may fail here: field n has value type int|string|null, which is not accepted by property n (int).", 17, $unvalidated],
				[
					"Form field n has value type int, which the PHPDoc type of property n of mapped type {$ns}MappedDtoPositive (int<1, max>) does not allow.",
					45,
					'Nette checks only the native type int: the mapped object would hold a value its PHPDoc type forbids.',
				],
				[
					"Form field n is omitted from the values, so typed property \$n of mapped type {$ns}MappedDtoPair, which has no default, is left uninitialized.",
					54,
					'A disabled or omitted control is not written into the mapped object.',
				],
				[
					"Form field m may be missing from the values, so typed property \$m of mapped type {$ns}MappedDtoPair, which has no default, may be left uninitialized.",
					54,
					'The control is added, disabled or omitted on some paths only.',
				],
				[
					"Form field n may be missing from the values, so typed property \$n of mapped type {$ns}MappedDtoInt, which has no default, may be left uninitialized.",
					66,
					'The control is added, disabled or omitted on some paths only.',
				],
			],
		);
	}

}
