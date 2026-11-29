<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use ArrayObject;
use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class OpenQuestionsTest extends BaseTestCase
{

	public function testAQuestionAskingItselfIsCutAndItsAnswerKept(): void
	{
		$questions = new OpenQuestions();
		self::assertFalse($questions->ask('a'));
		$questions->enter('a');
		self::assertTrue($questions->ask('a'));
		self::assertSame([true, ['a' => true]], $questions->leave());
		self::assertSame(1, $questions->cuts());
		self::assertSame(1, $questions->generation());
		self::assertFalse($questions->ask('a'));
	}

	/**
	 * @return iterable<string, array{list<string>}>
	 */
	public static function provideOrders(): iterable
	{
		yield 'a first' => [['a', 'b']];
		yield 'b first' => [['b', 'a']];
	}

	/**
	 * @param list<string> $order
	 *
	 * @dataProvider provideOrders
	 */
	public function testTwoQuestionsAskingEachOtherAreCutForEachOtherWhicheverIsAskedFirst(array $order): void
	{
		[$first, $second] = $order;
		$questions = new OpenQuestions();

		// The first round finds the cycle: both answers are provisional, and so is their asker.
		$questions->enter('outer');
		$questions->enter($first);
		self::assertFalse($questions->ask($second));
		$questions->enter($second);
		self::assertTrue($questions->ask($first));
		self::assertSame([false, [$first => true]], $questions->leave());
		self::assertSame([false, [$second => false]], $questions->leave());
		self::assertFalse($questions->leave()[0]);

		// Asked again in any order, each is computed with the other cut, and the answers are kept.
		foreach (['a', 'b'] as $key) {
			$other = $key === 'a' ? 'b' : 'a';
			self::assertFalse($questions->ask($key));
			$questions->enter($key);
			self::assertTrue($questions->ask($other));
			self::assertSame([true, [$other => true]], $questions->leave());
		}

		self::assertFalse($questions->isCut('a'));
		self::assertFalse($questions->isCut('b'));
	}

	// A guard re-entering itself directly (through a computation that is no question) is cut for itself only: what the
	// frames above it computed is provisional while it is open, and the guard's own frame is not. Re-entered through a
	// question, it runs again nested, so the question is answered as where it is asked first, and joins no cycle.
	public function testAGuardIsCutForItselfOnlyAndMakesWhatItsCutReachesProvisionalWhileOpen(): void
	{
		$questions = new OpenQuestions();
		$questions->enter('outer');
		self::assertFalse($questions->guard('g'));
		$questions->enterGuard('g');
		$questions->enter('pass', false);
		self::assertTrue($questions->guard('g'));
		self::assertSame([false, []], $questions->leave());
		self::assertSame(['g'], $questions->lastTaint());
		self::assertSame(['g'], $questions->lastCut());
		self::assertTrue($questions->valid(['g']));
		self::assertSame([true, []], $questions->leave());
		self::assertSame([], $questions->lastTaint());
		self::assertFalse($questions->valid(['g']));

		$questions->enterGuard('g');
		self::assertFalse($questions->ask('form'));
		$questions->enter('form');
		self::assertFalse($questions->guard('g'));
		$questions->enterGuard('g');
		self::assertTrue($questions->ask('form'));
		self::assertSame([true, ['form' => true]], $questions->leave());
		self::assertTrue($questions->valid(['g']));
		self::assertSame([true, []], $questions->leave());
		self::assertSame(['form'], $questions->lastCut());
		self::assertSame(['form'], $questions->cycleMembers('form'));
		self::assertSame([true, ['form' => false]], $questions->leave());
		self::assertFalse($questions->valid(['g']));
		self::assertSame([true, []], $questions->leave());
		self::assertSame([], $questions->lastCut());
		self::assertSame(2, $questions->cuts());
	}

	public function testAComputationProvisionalWithNoQuestionOpenRunsAtMostTwice(): void
	{
		$questions = new OpenQuestions();
		$computed = new ArrayObject();
		$always = static function () use ($computed): array {
			$computed->append(true);

			return [$computed->count(), true];
		};

		self::assertSame(2, $questions->settling($always));
		self::assertCount(2, $computed);

		$questions->enter('outer');
		self::assertSame(3, $questions->settling($always));
		self::assertCount(3, $computed);
		$questions->leave();

		$settled = static function () use ($computed): array {
			$computed->append(true);

			return [$computed->count(), false];
		};
		self::assertSame(4, $questions->settling($settled));
		self::assertCount(4, $computed);
	}

	public function testAComputationThatIsNoQuestionIsNeverCutAndRecordsWhatItConsulted(): void
	{
		$questions = new OpenQuestions();
		$questions->enter('form');
		$questions->enter('pass', false);
		self::assertFalse($questions->ask('pass'));
		self::assertTrue($questions->ask('form'));
		self::assertFalse($questions->ask('other'));
		self::assertSame([true, ['pass' => false, 'form' => true, 'other' => false]], $questions->leave());
		self::assertTrue($questions->isCut('form'));
		self::assertSame([true, []], $questions->leave());
		self::assertFalse($questions->isCut('form'));
	}

	public function testTheCutsBeneathAFrameLeaveOutAQuestionCutOnlyInsideItself(): void
	{
		$questions = new OpenQuestions();
		$questions->enter('outer');
		$questions->enter('self');
		self::assertTrue($questions->ask('self'));
		$questions->leave();
		self::assertSame(['self'], $questions->lastCut());
		$questions->reuse(['earlier']);
		$questions->leave();
		self::assertSame(['earlier'], $questions->lastCut());
		self::assertTrue($questions->isIdle());
		self::assertSame(['self'], $questions->cycleMembers('self'));
	}

	public function testTheMembersOfACycle(): void
	{
		$questions = new OpenQuestions();
		$questions->enter('a');
		$questions->enter('b');
		self::assertTrue($questions->ask('a'));
		$questions->leave();
		self::assertSame(['a'], $questions->lastCut());
		$questions->leave();
		self::assertSame(['a'], $questions->lastCut());
		self::assertSame(['a', 'b'], $questions->cycleMembers('b'));
		self::assertSame(['a', 'b'], $questions->cycleMembers('a'));
	}

}
