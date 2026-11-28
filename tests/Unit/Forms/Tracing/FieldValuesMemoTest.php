<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Tracing\FieldRecord;
use OriPhpstan\Nette\Forms\Tracing\FieldValues;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * The projections of one body's read positions resolve each distinct record once (a builder of N controls read by
 * `addConditionOn($form['x'], …)` projected N forms of up to N controls, each control resolved again: N² resolutions).
 */
final class FieldValuesMemoTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../Inference/phpstan-test.neon'];
	}

	public function testEqualRecordsAreResolvedOnceWhileRemembering(): void
	{
		$values = self::values();
		$record = static fn (): FieldRecord => FieldRecord::created(null, null, self::class)
			->withRequired(Certainty::HAPPENS);
		$before = $values->resolved();

		$values->remembering(static function () use ($values, $record): void {
			for ($i = 0; $i < 50; $i++) {
				$values->resolution(TextInput::class, $record());
				$values->resolution(TextInput::class, $record()->joinedWith($record()));
			}
		});
		$remembered = $values->resolved();
		self::assertSame(1, $remembered - $before);

		$values->resolution(TextInput::class, $record());
		$values->resolution(TextInput::class, $record());
		$after = $values->resolved();
		self::assertSame(2, $after - $remembered);
	}

	private static function values(): FieldValues
	{
		$traced = self::getContainer()->getService('orisai.nette.forms.tracedShapes');
		$factory = new ReflectionMethod($traced, 'values');
		$factory->setAccessible(true);
		$values = $factory->invoke($traced);
		self::assertInstanceOf(FieldValues::class, $values);

		return $values;
	}

}
