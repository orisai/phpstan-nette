<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\QuestionCycles;
use OriPhpstan\Trace\Support\OpenQuestions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class QuestionCyclesTest extends BaseTestCase
{

	public function testAMemberOfAKnownCycleIsCutBeneathAnother(): void
	{
		$questions = new OpenQuestions();
		$questions->enter('a');
		self::assertFalse($questions->ask('b'));
		$questions->leave();

		$questions->enter('open');
		QuestionCycles::know($questions, ['a', 'b', 'c']);
		self::assertTrue($questions->isCut('open'));
		$questions->enter('a');
		self::assertTrue($questions->ask('b'));
		self::assertFalse($questions->ask('d'));
		$questions->leave();
		[$settled] = $questions->leave();
		self::assertTrue($settled);
	}

	public function testAnswersAskedForStandForTheirCycles(): void
	{
		$questions = new OpenQuestions();
		QuestionCycles::know($questions, []);
		QuestionCycles::know($questions, ['a', 'b']);

		self::assertSame(
			['a' => true, 'd' => false, 'b' => false],
			QuestionCycles::closed($questions, ['a' => true, 'd' => false]),
		);
	}

}
