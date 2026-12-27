<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\PositionedFiles;
use OriPhpstan\Nette\Latte\Bridge\RenderSiteFact;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class PositionedFilesTest extends BaseTestCase
{

	public function testAFileTheFactsNameIsPositioned(): void
	{
		$files = new PositionedFiles((new PhpRenderFacts(
			[],
			[],
			null,
			[new RenderSiteFact(false, null, ['file' => '/app/Page.php', 'line' => 3])],
			['/app/Page.php', '/app/shared.php'],
		))->toArray());

		self::assertTrue($files->mayHold('/app/Page.php'));
		self::assertFalse($files->mayHold('/app/shared.php'));
		self::assertTrue($files->mayHold('/app/page.latte'));
	}

	public function testALineWithoutItsFileMayBeOfAnyFile(): void
	{
		$files = new PositionedFiles((new PhpRenderFacts(
			[],
			[],
			null,
			[],
			['/app/shared.php'],
			[],
			[],
			[
				new MutationFact(
					MutationFact::KIND_SET_VIEW,
					MutationFact::PHASE_ACTION,
					MutationFact::EFFECTIVE_YES,
					3,
					null,
				),
			],
		))->toArray());

		self::assertTrue($files->mayHold('/app/shared.php'));
	}

	public function testSeveralCreationsMayBeInTheOrderOfTheirOffsets(): void
	{
		$creation = ['file' => '/app/Page.php', 'line' => 3];

		self::assertFalse(
			(new PositionedFiles(['renderContexts' => [['creations' => [$creation]]]]))->mayHold('/app/shared.php'),
		);
		self::assertTrue(
			(new PositionedFiles(['renderContexts' => [['creations' => [$creation, $creation]]]]))->mayHold(
				'/app/shared.php',
			),
		);
	}

}
