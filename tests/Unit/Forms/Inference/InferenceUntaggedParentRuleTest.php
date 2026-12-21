<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormsTags;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_map;

/**
 * @extends InferenceRuleTest<TagOverrideRule>
 */
final class InferenceUntaggedParentRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent\\';

	private const Tip = 'Declare the tag on the overridden method, upstream or in a stub file.';

	/** @return TagOverrideRule */
	protected function getRule(): Rule
	{
		$container = self::getContainer();

		return new TagOverrideRule([
			new FormsTags(
				TestGuard::of($container),
				true,
				$container->getByType(ControlAnnotationValueTypeReader::class),
			),
		], $container->getService('orisai.nette.tagFiles'));
	}

	public function testATagContradictingAnUntaggedParentElsewhereIsReported(): void
	{
		$this->analyse(self::files(['RefinesInput', 'RefinesContainer']), self::errors());
	}

	public function testATagContradictingAnAnalysedUntaggedParentIsReportedTheSame(): void
	{
		$this->analyse(
			self::files(['PlainInput', 'RefinesInput', 'PlainContainer', 'RefinesContainer']),
			self::errors(),
		);
	}

	public function testATagInheritedFromAnInterfaceIsCheckedAgainstAnUntaggedParent(): void
	{
		$this->analyse(self::files(['PlainInput', 'LoosensValue', 'InheritsLooseInput']), [
			[
				'@orisai-nette-form-modifier nullable of ' . self::Namespace . 'InheritsLooseInput::loose() (inherited from '
					. self::Namespace . 'LoosensValue::loose()) is incompatible with ' . self::Namespace
					. 'PlainInput::loose(), which declares no @orisai-nette-form-modifier: a caller of the overridden method'
					. ' reads the value it had, never null.',
				8,
				self::Tip,
			],
		]);
	}

	public function testAnOverrideOfAMethodOurStubTagsIsCheckedAgainstTheTag(): void
	{
		$this->analyse(self::files(['FormatsDate']), [
			[
				'@orisai-nette-form-read-by-arg *=bool of ' . self::Namespace . 'FormatsDate::setFormat() is incompatible'
					. ' with @orisai-nette-form-read-by-arg *=string; object=DateTimeImmutable; timestamp=int of'
					. ' Nette\Forms\Controls\DateTimeControl::setFormat(): for any other argument it reads bool, where a'
					. ' caller of the overridden method reads string.',
				11,
				'A caller holding the overridden method\'s class relies on its tag: an override may widen the arguments it'
					. ' accepts; may narrow the read type it leaves for each.',
			],
		]);
	}

	/**
	 * @param list<string> $names
	 * @return list<string>
	 */
	private static function files(array $names): array
	{
		return array_map(
			static fn (string $name): string => __DIR__ . '/Fixtures/Rule/UntaggedParent/' . $name . '.php',
			$names,
		);
	}

	/**
	 * @return list<array{string, int, string}>
	 */
	private static function errors(): array
	{
		$ns = self::Namespace;

		return [
			[
				'@orisai-nette-form-disabler of ' . $ns . 'RefinesContainer::freeze() is incompatible with ' . $ns
					. 'PlainContainer::freeze(), which declares no @orisai-nette-form-disabler: a caller of the overridden'
					. ' method reads every control in getValues().',
				15,
				self::Tip,
			],
			[
				'@orisai-nette-form-modifier nullable of ' . $ns . 'RefinesInput::loose() is incompatible with ' . $ns
					. 'PlainInput::loose(), which declares no @orisai-nette-form-modifier: a caller of the overridden'
					. ' method reads the value it had, never null.',
				17,
				self::Tip,
			],
			[
				'@orisai-nette-form-read-by-arg *=string; plain=int of ' . $ns . 'RefinesInput::setMode() is incompatible'
					. ' with ' . $ns . 'PlainInput::setMode(), which declares no @orisai-nette-form-read-by-arg: for'
					. ' argument plain it reads int, where a caller of the overridden method reads string.',
				23,
				self::Tip,
			],
			[
				'@orisai-nette-form-replicator #1 Kdyby\\Replicator\\Container of ' . $ns . 'RefinesContainer::addCopies()'
					. ' is incompatible with ' . $ns . 'PlainContainer::addCopies(), which declares no'
					. ' @orisai-nette-form-replicator: the replicator must be ' . $ns . 'RowsContainer or its subclass,'
					. ' the class the overridden method returns.',
				26,
				self::Tip,
			],
			[
				'@orisai-nette-form-disabler of ' . $ns . 'RefinesContainer::lock() is incompatible with ' . $ns
					. 'Lockable::lock(), which declares no @orisai-nette-form-disabler: a caller of the overridden method'
					. ' reads every control in getValues().',
				32,
				self::Tip,
			],
			[
				'@orisai-nette-form-disabler of ' . $ns . 'RefinesContainer::freezeAll() is incompatible with ' . $ns
					. 'FreezesAll::freezeAll(), which declares no @orisai-nette-form-disabler: a caller of the overridden'
					. ' method reads every control in getValues().',
				53,
				self::Tip,
			],
		];
	}

}
