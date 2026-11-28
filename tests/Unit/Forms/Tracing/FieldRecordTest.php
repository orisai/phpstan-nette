<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Tracing\FieldRecord;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/**
 * The values a record keeps written are a set: a path joining a path that went on from it (a branch changing the
 * record on one side) keeps each value once, however many such joins follow one another. Past MAX_WRITTEN distinct
 * values the record is written with something the analysis does not know, as by an argument it cannot read.
 */
final class FieldRecordTest extends BaseTestCase
{

	public function testAJoinWithAPathGoingOnFromItKeepsEachWrittenValueOnce(): void
	{
		$record = FieldRecord::created(null, null, self::class)
			->withWritten(new ConstantStringType('a'))
			->withWritten(new ConstantIntegerType(1));
		for ($i = 0; $i < 10; $i++) {
			$record = $record->joinedWith($record->withDisabled(Certainty::HAPPENS));
		}

		self::assertCount(2, $record->getWritten());
		self::assertFalse($record->isWrittenUnknown());
		$written = $record->writtenType();
		self::assertNotNull($written);
		self::assertSame("1|'a'", $written->describe(VerbosityLevel::precise()));
	}

	public function testTheSameValueWrittenAgainIsKeptOnce(): void
	{
		$record = FieldRecord::created(null, null, self::class);
		for ($i = 0; $i < 64; $i++) {
			$record = $record->withWritten(new ConstantStringType('a'));
		}

		self::assertCount(1, $record->getWritten());
	}

	public function testPastTheBoundTheRecordIsWrittenWithSomethingUnknown(): void
	{
		$record = FieldRecord::created(null, null, self::class);
		for ($i = 0; $i < FieldRecord::MAX_WRITTEN; $i++) {
			$record = $record->withWritten(new ConstantIntegerType($i));
		}

		self::assertCount(FieldRecord::MAX_WRITTEN, $record->getWritten());
		self::assertFalse($record->isWrittenUnknown());

		$joined = $record->joinedWith(
			FieldRecord::created(null, null, self::class)->withWritten(
				new ConstantIntegerType(FieldRecord::MAX_WRITTEN),
			),
		);
		self::assertTrue($joined->isWrittenUnknown());
		self::assertSame([], $joined->getWritten());
		self::assertNull($joined->writtenType());

		$written = $record->withWritten(new ConstantStringType('more'));
		self::assertTrue($written->isWrittenUnknown());
		self::assertSame([], $written->getWritten());
		self::assertTrue($written->withWritten(new ConstantStringType('again'))->isWrittenUnknown());
		self::assertCount(0, $written->joinedWith($record)->getWritten());
	}

	public function testAnUnknownWriteOnOnePathMakesTheJoinUnknown(): void
	{
		$record = FieldRecord::created(null, null, self::class)->withWritten(new ConstantStringType('a'));
		$joined = $record->joinedWith($record->withWritten(null));
		self::assertTrue($joined->isWrittenUnknown());
		self::assertSame([], $joined->getWritten());
	}

}
