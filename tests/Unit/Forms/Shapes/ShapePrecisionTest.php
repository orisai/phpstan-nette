<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Shapes;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\StringType;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class ShapePrecisionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testWhichAnswerAReadTakes(): void
	{
		$precision = new ShapePrecision(self::createReflectionProvider());
		$closed = self::shape(Form::class, ['a' => Certainty::HAPPENS]);
		$open = $closed->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
		$more = self::shape(UiForm::class, ['a' => Certainty::HAPPENS, 'b' => Certainty::MAYBE]);

		self::assertSame(ShapePrecision::EQUAL, $precision->compare($closed, $closed));
		self::assertSame(ShapePrecision::TRACED, $precision->compare($closed, $open));
		self::assertSame(ShapePrecision::TRACED, $precision->compare($more, $open));
		self::assertSame(ShapePrecision::INDEXED, $precision->compare($open, $closed));
		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare(self::shape(Form::class, ['a' => Certainty::MAYBE]), $closed),
		);
		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare(self::shape(Form::class, ['a' => Certainty::HAPPENS], new StringType()), $closed),
		);
		self::assertSame(
			ShapePrecision::CONTRADICTS,
			$precision->compare(
				self::shape(Form::class, ['a' => Certainty::HAPPENS, 'b' => Certainty::HAPPENS]),
				$closed,
			),
		);

		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare(
				$closed,
				self::shape(Form::class, ['a' => Certainty::HAPPENS, 'b' => Certainty::MAYBE]),
			),
			'a name the indexed shape may hold is not given up',
		);
		self::assertSame(
			ShapePrecision::TRACED,
			$precision->compare($closed, $closed->withUnknownReason(UnknownReason::CALLBACK_TIMING)),
			'the trace runs the stored callbacks the indexed shape opens for',
		);
		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare($closed, $closed->withUnknownReason(UnknownReason::PROPERTY_WRITE_UNMODELLED)),
			'the indexed shape opens for a property write the trace does not read',
		);
		self::assertSame(
			ShapePrecision::TRACED,
			$precision->compare(
				self::shape(Form::class, ['a' => Certainty::HAPPENS, 'b' => Certainty::MAYBE])
					->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED),
				$closed->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED)
					->withUnknownReason(UnknownReason::DYNAMIC_NAME),
			),
			'the trace folds the adds from outside the builder and opens for those it does not',
		);
		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare(self::shape(Form::class, ['a' => Certainty::HAPPENS], null, true), $open),
			'a flag differs',
		);
		self::assertSame(
			ShapePrecision::INDEXED,
			$precision->compare(
				FormShape::empty(TextInput::class)->withUnknownReason(UnknownReason::NON_ENUMERABLE_CLOSURE),
				FormShape::empty(Form::class),
			),
			'the class of an open shape may be a guess: no contradiction',
		);
		self::assertSame($closed, $precision->select($closed, self::shape(Form::class, ['a' => Certainty::HAPPENS])));
		self::assertSame($more, $precision->select($open, $more));

		$selected = $precision->select($closed, self::shape(Form::class, ['b' => Certainty::HAPPENS]));
		self::assertSame([UnknownReason::UNRESOLVED_ORIGIN], $selected->getUnknown()->getReasons());
		self::assertSame(Certainty::MAYBE, $selected->getSlots()['a']->getPresence());
		self::assertSame(Certainty::MAYBE, $selected->getSlots()['b']->getPresence());
		self::assertSame($closed, $precision->select($closed, null));
	}

	/**
	 * @param array<string, Certainty::*> $names
	 */
	private static function shape(
		string $class,
		array $names,
		?StringType $type = null,
		bool $required = false
	): FormShape
	{
		$slots = [];
		foreach ($names as $name => $presence) {
			$slots[$name] = new ComponentSlot(
				$name,
				$type ?? new ConstantStringType('x'),
				$presence,
				[],
				TextInput::class,
				false,
				null,
				$required,
			);
		}

		return FormShape::empty($class)->withSlotsAndContainers($slots, []);
	}

}
