<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use function assert;
use function glob;

/**
 * The existence findings judged over what the workers resolved are the same, and the end of the run neither types a
 * fact nor reflects a class.
 */
final class ComponentExistenceResolvedTest extends ComponentExistenceRuleTest
{

	private const Fixtures = __DIR__ . '/../../Doubles/Component/Existence';

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	public function testTheJudgementReflectsNothing(): void
	{
		$this->assertJudgedWithoutReflection();
	}

	public function testTheJudgementReflectsNothingWhenTheFilesAreAnalysedAgain(): void
	{
		// The parent's tests ran in this process and analysed the fixtures before: their workers send the pending
		// profiles again.
		$this->assertJudgedWithoutReflection();
		$this->assertJudgedWithoutReflection();
	}

	private function assertJudgedWithoutReflection(): void
	{
		$adds = self::getContainer()->getService('orisai.nette.component.adds');
		assert($adds instanceof ComponentAdds);
		$files = glob(self::Fixtures . '/*.php');
		self::assertNotFalse($files);
		$before = clone $adds->statistics();
		$this->gatherAnalyserErrors($files);
		$after = $adds->statistics();
		self::assertSame(
			['typed' => 0, 'reflected' => 0],
			['typed' => $after->typed - $before->typed, 'reflected' => $after->reflected - $before->reflected],
		);
		self::assertGreaterThan(0, $after->resolved - $before->resolved);
	}

}
