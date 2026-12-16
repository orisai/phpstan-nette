<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormsMethodTags;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_map;

/**
 * @extends InferenceRuleTest<TagOverrideRule>
 */
final class InferenceTagOverrideRuleTest extends InferenceRuleTest
{

	private const REPLICATOR_TIP = 'A caller holding the overridden method\'s class relies on its tag: an override must'
		. ' keep the position of the factory argument; may narrow the class of the replicator it registers.';

	private const TIP = 'A caller holding the overridden method\'s class relies on its tag: an override must keep the'
		. ' parameters it registers components under; may narrow the class of each component it registers.';

	private bool $enabled = true;

	/** @return TagOverrideRule */
	protected function getRule(): Rule
	{
		return new TagOverrideRule([
			new FormsMethodTags(
				TestGuard::of(self::getContainer()),
				$this->enabled,
				self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
			),
		], new TagFiles());
	}

	public function testAnInterfaceMethodsTagIsChecked(): void
	{
		$namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\\';
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TagOverride/' . $name . '.php',
				['RegistersPhone', 'PhoneInput', 'FromInterface'],
			),
			[
				[
					'@orisai-nette-form-adds $name Nette\\Forms\\Controls\\TextInput of ' . $namespace
						. 'FromInterface::addPhone() is incompatible with @orisai-nette-form-adds $name ' . $namespace
						. 'PhoneInput of ' . $namespace . 'RegistersPhone::addPhone(): the component under parameter #1'
						. ' must be ' . $namespace . 'PhoneInput or its subclass.',
					12,
					self::TIP,
				],
			],
		);
	}

	public function testEachMethodTagIsChecked(): void
	{
		$namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\\';
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TagOverride/' . $name . '.php',
				['MethodTags', 'OverridesMethodTags'],
			),
			[
				[
					'@orisai-nette-form-modifier nullable of ' . $namespace . 'OverridesMethodTags::strict() is incompatible'
						. ' with @orisai-nette-form-modifier required of ' . $namespace . 'MethodTags::strict(): a caller of'
						. ' the overridden method reads a value, never null.',
					11,
					'A caller holding the overridden method\'s class relies on its tag: an override may narrow the read'
						. ' type it leaves the control.',
				],
				[
					'@orisai-nette-form-read-by-arg plain=int of ' . $namespace . 'OverridesMethodTags::setMode() is'
						. ' incompatible with @orisai-nette-form-read-by-arg *=string; plain=int of ' . $namespace
						. 'MethodTags::setMode(): for any other argument it reads mixed, where a caller of the overridden'
						. ' method reads string.',
					23,
					'A caller holding the overridden method\'s class relies on its tag: an override may widen the'
						. ' arguments it accepts; may narrow the read type it leaves for each.',
				],
				[
					'@orisai-nette-form-replicator #1 Kdyby\\Replicator\\Container of ' . $namespace
						. 'OverridesMethodTags::addRows() is incompatible with @orisai-nette-form-replicator #1 ' . $namespace
						. 'RowsReplicator of ' . $namespace . 'MethodTags::addRows(): the replicator must be ' . $namespace
						. 'RowsReplicator or its subclass.',
					35,
					self::REPLICATOR_TIP,
				],
				[
					'@orisai-nette-form-replicator #2 Kdyby\\Replicator\\Container of ' . $namespace
						. 'OverridesMethodTags::addCopies() is incompatible with @orisai-nette-form-replicator #1'
						. ' Kdyby\\Replicator\\Container of ' . $namespace . 'MethodTags::addCopies(): the factory argument'
						. ' must stay #1.',
					41,
					self::REPLICATOR_TIP,
				],
			],
		);
	}

	public function testTheTagsOfADisabledAreaAreNotChecked(): void
	{
		$this->enabled = false;
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TagOverride/' . $name . '.php',
				['Base', 'PhoneInput', 'Conflicting', 'Incompatible'],
			),
			[],
		);
	}

	public function testAnOverridesTagMustKeepEveryCallerOfTheParentRight(): void
	{
		$namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\\';
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TagOverride/' . $name . '.php',
				['Base', 'PhoneInput', 'MobileInput', 'Conflicting', 'Narrower', 'Incompatible'],
			),
			[
				[
					'@orisai-nette-form-adds $name Nette\Forms\Controls\TextInput of ' . $namespace
						. 'Incompatible::addPhone() is incompatible with @orisai-nette-form-adds $name ' . $namespace
						. 'PhoneInput of ' . $namespace . 'Base::addPhone(): the component under parameter #1 must be '
						. $namespace . 'PhoneInput or its subclass.',
					13,
					self::TIP,
				],
				[
					'@orisai-nette-form-adds $label Nette\Forms\Controls\TextInput of ' . $namespace
						. 'Incompatible::addField() is incompatible with @orisai-nette-form-adds $name'
						. ' Nette\Forms\Controls\TextInput of ' . $namespace . 'Base::addField(): it must also register'
						. ' under parameter #2 $name.',
					19,
					self::TIP,
				],
				[
					'@orisai-nette-form-adds $name Nette\\Forms\\Controls\\TextInput, $other Nette\\Forms\\Controls\\TextInput of '
						. $namespace . 'Incompatible::addExtra() is incompatible with @orisai-nette-form-adds $name'
						. ' Nette\\Forms\\Controls\\TextInput of ' . $namespace . 'Base::addExtra(): parameter #2 $other'
						. ' registers a component the overridden method does not.',
					28,
					self::TIP,
				],
				[
					$namespace . 'Incompatible::addConflicting() inherits @orisai-nette-form-adds $name'
						. ' Nette\Forms\Controls\TextInput from ' . $namespace . 'Base::addConflicting() and'
						. ' @orisai-nette-form-adds $name ' . $namespace . 'PhoneInput from ' . $namespace
						. 'Conflicting::addConflicting(); declare one compatible with both.',
					35,
				],
			],
		);
	}

}
