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

		$selected = $precision->select($closed, self::shape(Form::class, ['b' => Certainty::HAPPENS]));
		self::assertSame([UnknownReason::UNRESOLVED_ORIGIN], $selected->getUnknown()->getReasons());
		self::assertSame(Certainty::MAYBE, $selected->getSlots()['a']->getPresence());
		self::assertSame(Certainty::MAYBE, $selected->getSlots()['b']->getPresence());
		self::assertSame($closed, $precision->select($closed, null));
	}

	/**
	 * @param array<string, Certainty::*> $names
	 */
	private static function shape(string $class, array $names, ?StringType $type = null): FormShape
	{
		$slots = [];
		foreach ($names as $name => $presence) {
			$slots[$name] = new ComponentSlot(
				$name,
				$type ?? new ConstantStringType('x'),
				$presence,
				[],
				TextInput::class,
			);
		}

		return FormShape::empty($class)->withSlotsAndContainers($slots, []);
	}

}
