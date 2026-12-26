<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ExistencePendingJudgement;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\LatteComponent\TemplatePendingJudgement;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * The end-of-run judgements read each pending entry once, and an entry without partials gives no answer to judge.
 */
final class PendingJudgementsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAComponentReadPendingTwiceOrWithoutPartialsIsJudgedNot(): void
	{
		$entry = [ExistencePendingJudgement::READ, 'grid', 'App\GridControl', 12, [], null];

		$judgement = new ExistencePendingJudgement($this->existence());

		self::assertSame(
			[],
			$judgement->judge(
				'/app/GridControl.php',
				[$entry, $entry],
				$this->adds(),
				new CollectedDataNode([], false),
			),
		);
	}

	public function testATemplateReadPendingTwiceOrWithoutPartialsIsJudgedNot(): void
	{
		$entry = ['grid', 'App\GridControl', 'control', 3, [], null, false, null, null, false];

		$judgement = new TemplatePendingJudgement($this->existence());

		self::assertSame(
			[],
			$judgement->judge('/app/grid.latte', [$entry, $entry], $this->adds(), new CollectedDataNode([], false)),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-test.neon'];
	}

	private function existence(): ChildExistence
	{
		$existence = self::getContainer()->getService('orisai.nette.component.childExistence');
		assert($existence instanceof ChildExistence);

		return $existence;
	}

	private function adds(): ChildAdds
	{
		return $this->createStub(ChildAdds::class);
	}

}
