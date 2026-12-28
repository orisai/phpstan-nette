<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormsTags;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_map;

/**
 * The class tags a subclass inherits and keeps compatible, checked at the subclass.
 *
 * @extends InferenceRuleTest<TagOverrideRule>
 */
final class InferenceClassTagOverrideRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ClassTag\\';

	private const Tip = 'A caller holding the class a subclass extends relies on its tag: a subclass ';

	private const ReadTip = self::Tip . 'may narrow the read type, or specialise it within its bound.';

	private const WriteTip = self::Tip . 'may widen the write type, or specialise it within its bound.';

	private const ReplicatorTip = self::Tip . 'must keep the position of the factory argument; may narrow the class of the'
		. ' replicator.';

	/** @return TagOverrideRule */
	protected function getRule(): Rule
	{
		$container = self::getContainer();
		$tags = new FormsTags(
			TestGuard::of($container),
			true,
			$container->getByType(ControlAnnotationValueTypeReader::class),
		);

		return new TagOverrideRule([$tags], $container->getService('orisai.nette.tagFiles'), [$tags]);
	}

	public function testReadType(): void
	{
		$this->analyse(self::files([
			'ReadsString',
			'ReadsNonEmpty',
			'ReadsInt',
			'ReadsNarrowBound',
			'ReadsWideBound',
			'ReadsWithin',
			'ReadsWithinInt',
			'ReadsWithinFloat',
			'ReadsWithinIntBound',
			'ReadsWithinWideBound',
			'ReadsIntInterface',
			'ReadsFromInterface',
			'ReadsConflicting',
			'ReadsStringFromInterface',
		]), [
			[
				self::Namespace . 'ReadsConflicting inherits @orisai-nette-form-read-type string from ' . self::Namespace
					. 'ReadsString and @orisai-nette-form-read-type int from ' . self::Namespace . 'ReadsIntInterface;'
					. ' declare one compatible with both.',
				5,
			],
			self::error(
				'read-type float',
				'ReadsWithinFloat',
				'read-type string of int|string',
				'ReadsWithin',
				'it reads float, outside the bound int|string',
				8,
				self::ReadTip,
			),
			self::error(
				'read-type int of mixed',
				'ReadsWithinWideBound',
				'read-type string of int|string',
				'ReadsWithin',
				'its bound mixed lies outside the bound int|string',
				8,
				self::ReadTip,
			),
			self::error(
				'read-type int',
				'ReadsInt',
				'read-type string',
				'ReadsString',
				'it reads int, where a caller holding the class reads string',
				8,
				self::ReadTip,
			),
			self::error(
				'read-type string of mixed',
				'ReadsWideBound',
				'read-type string',
				'ReadsString',
				'its bound mixed would let a subclass read more than string, what a caller holding the class reads',
				8,
				self::ReadTip,
			),
			self::error(
				'read-type string',
				'ReadsStringFromInterface',
				'read-type int',
				'ReadsIntInterface',
				'it reads string, where a caller holding the class reads int',
				8,
				self::ReadTip,
			),
		]);
	}

	public function testWriteType(): void
	{
		$this->analyse(self::files([
			'WritesString',
			'WritesWithin',
			'WritesIntWithOwnRead',
			'WritesIntWithoutRead',
			'WritesWiderWithoutRead',
			'WritesFloat',
			'WritesWideBound',
			'WritesIntOfNumbers',
			'WritesOutsideNewBound',
		]), [
			self::error(
				'write-type int of float|int',
				'WritesIntOfNumbers',
				'write-type string',
				'WritesString',
				'it accepts int, where a caller holding the class writes string',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type int',
				'WritesIntWithoutRead',
				'write-type string of int|string',
				'WritesWithin',
				'it accepts less than string, so it must declare a @orisai-nette-form-read-type of its own',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type float',
				'WritesFloat',
				'write-type string of int|string',
				'WritesWithin',
				'it accepts float, outside the bound int|string',
				9,
				self::WriteTip,
			),
			self::error(
				'write-type int of mixed',
				'WritesWideBound',
				'write-type string of int|string',
				'WritesWithin',
				'its bound mixed lies outside the bound int|string',
				9,
				self::WriteTip,
			),
			self::error(
				'write-type string',
				'WritesOutsideNewBound',
				'write-type int of float|int',
				'WritesIntOfNumbers',
				'it accepts string, outside the bound float|int',
				8,
				self::WriteTip,
			),
		]);
	}

	/**
	 * As a class fixing a template's argument, a type alone holds for every class below it.
	 */
	public function testAWriteTypeAloneIsFixedBelow(): void
	{
		$this->analyse(self::files([
			'WritesWithin',
			'WritesString',
			'WritesWider',
			'WritesNarrower',
			'WritesBounded',
			'WritesInt',
			'WritesIntWithOwnRead',
			'WritesFloatOverInt',
			'WritesStringOverInt',
			'WritesBoolBelowTwo',
			'WritesWideBoundOverInt',
			'WritesNumbersOverInt',
			'WritesIntBelowNumbers',
			'WritesNumbersInterface',
			'WritesIntOfBoth',
			'WritesBoolOfBoth',
			'WritesStringOfBothAgain',
			'WritesUntagged',
			'WritesFloatBelowUntagged',
		]), [
			self::error(
				'write-type bool',
				'WritesBoolBelowTwo',
				'write-type string',
				'WritesStringOverInt',
				'it accepts bool, where a caller holding the class writes string',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type bool',
				'WritesBoolOfBoth',
				'write-type int',
				'WritesIntOfBoth',
				'it accepts bool, where a caller holding the class writes int',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type float',
				'WritesFloatBelowUntagged',
				'write-type string of int|string',
				'WritesWithin',
				'it accepts float, outside the bound int|string',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type float',
				'WritesFloatOverInt',
				'write-type int',
				'WritesIntWithOwnRead',
				'it accepts float, where a caller holding the class writes int',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type int of mixed',
				'WritesWideBoundOverInt',
				'write-type int',
				'WritesIntWithOwnRead',
				'its bound mixed would let a subclass accept less than int, what a caller holding the class writes',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type int',
				'WritesInt',
				'write-type string',
				'WritesString',
				'it accepts int, where a caller holding the class writes string',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type int',
				'WritesIntBelowNumbers',
				'write-type float|int',
				'WritesNumbersOverInt',
				'it accepts int, where a caller holding the class writes float|int',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type int|string of mixed',
				'WritesBounded',
				'write-type string',
				'WritesString',
				'its bound mixed would let a subclass accept less than string, what a caller holding the class writes',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type string',
				'WritesStringOfBothAgain',
				'write-type int',
				'WritesIntOfBoth',
				'it accepts string, where a caller holding the class writes int',
				8,
				self::WriteTip,
			),
			self::error(
				'write-type non-empty-string',
				'WritesNarrower',
				'write-type string',
				'WritesString',
				'it accepts non-empty-string, where a caller holding the class writes string',
				9,
				self::WriteTip,
			),
			self::error(
				'write-type string',
				'WritesStringOverInt',
				'write-type int',
				'WritesIntWithOwnRead',
				'it accepts string, where a caller holding the class writes int',
				9,
				self::WriteTip,
			),
		]);
	}

	public function testChoice(): void
	{
		$this->analyse(
			self::files(
				['Chooses', 'ChoosesInt', 'ChoosesMulti', 'ChoosesFloat', 'ChoosesBounded', 'ChoosesWithinBound', 'ChoosesOutsideBound'],
			),
			[
				self::error(
					'choice multi int|string',
					'ChoosesMulti',
					'choice single int|string',
					'Chooses',
					'it must stay single',
					8,
					self::Tip . 'must keep single or multi; may narrow the key type.',
				),
				self::error(
					'choice single float|int',
					'ChoosesFloat',
					'choice single int|string',
					'Chooses',
					'it takes keys float|int, where a caller holding the class reads int|string',
					9,
					self::Tip . 'must keep single or multi; may narrow the key type.',
				),
				self::error(
					'choice-open int',
					'ChoosesFloat',
					'choice-open string',
					'Chooses',
					'it reads int, where a caller holding the class reads string',
					9,
					self::Tip . 'may narrow the type of the free input, or specialise it within its bound.',
				),
				self::error(
					'choice-open bool',
					'ChoosesOutsideBound',
					'choice-open string of float|string',
					'ChoosesBounded',
					'it reads bool, outside the bound float|string',
					8,
					self::Tip . 'may narrow the type of the free input, or specialise it within its bound.',
				),
			],
		);
	}

	public function testReplicatorAndWizard(): void
	{
		$this->analyse(self::files([
			'Rows',
			'RowsSubclass',
			'RowsMoved',
			'RowsOther',
			'Steps',
			'StepsSame',
			'StepsRenamed',
		]), [
			self::error(
				'replicator #1 Kdyby\Replicator\Container',
				'RowsOther',
				'replicator #1 ' . self::Namespace . 'Rows',
				'Rows',
				'the replicator must be ' . self::Namespace . 'Rows or its subclass',
				8,
				self::ReplicatorTip,
			),
			self::error(
				'replicator #2 ' . self::Namespace . 'RowsMoved',
				'RowsMoved',
				'replicator #1 ' . self::Namespace . 'Rows',
				'Rows',
				'the factory argument must stay #1',
				8,
				self::ReplicatorTip,
			),
			self::error(
				'wizard createPage',
				'StepsRenamed',
				'wizard createStep',
				'Steps',
				'the prefix must stay createStep',
				8,
				self::Tip . 'must keep the prefix of the methods creating the steps.',
			),
		]);
	}

	/**
	 * @return array{string, int, string}
	 */
	private static function error(
		string $own,
		string $class,
		string $overridden,
		string $parent,
		string $reason,
		int $line,
		string $tip
	): array
	{
		return [
			'@orisai-nette-form-' . $own . ' on ' . self::Namespace . $class . ' is incompatible with @orisai-nette-form-'
				. $overridden . ' on ' . self::Namespace . $parent . ': ' . $reason . '.',
			$line,
			$tip,
		];
	}

	/**
	 * @param list<string> $names
	 * @return list<string>
	 */
	private static function files(array $names): array
	{
		return array_map(
			static fn (string $name): string => __DIR__ . '/Fixtures/Rule/ClassTag/' . $name . '.php',
			$names,
		);
	}

}
