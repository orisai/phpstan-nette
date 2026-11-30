<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Rule\Effects;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_slice;
use function count;
use function implode;
use function sprintf;

// The read point's answers as selections over the tracing core's variable effects answer as the syntax walks they
// replaced, over every PHP file of the tests, the sources and the installed vendor directory.
final class ReadPointDifferentialTest extends BaseTestCase
{

	public function testTheSelectionsAnswerAsTheWalksTheyReplaced(): void
	{
		$comparison = new ReadPointComparison();
		$comparison->compareFiles(ReadPointComparison::corpus());

		self::assertSame(
			[],
			$comparison->differences,
			sprintf(
				"%d differences, first:\n%s",
				count($comparison->differences),
				implode("\n", array_slice($comparison->differences, 0, 30)),
			),
		);
		self::assertLessThan(20, $comparison->unparsed);
		self::assertGreaterThan(1_000, $comparison->files);
		self::assertGreaterThan($comparison->files, $comparison->bodies);
		self::assertGreaterThan($comparison->bodies, $comparison->reads);
		self::assertGreaterThan($comparison->reads, $comparison->decisions);
	}

}
