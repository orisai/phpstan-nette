<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function implode;
use function sort;

/**
 * Matrix group G: include arguments read below the template they are passed to, each template depending on every
 * transitive includer and its own slice.
 */
final class IncludeArgumentInvalidationTest extends LatteInvalidationMatrixCase
{

	public function testAnArgumentEditReachesATemplateTwoIncludesDown(): void
	{
		$this->assertScenario(
			'args-two-hops',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'inc/a.latte',
						"{include 'b.latte', x => 'str'}\n",
					),
					'expect' => ['inc/c.latte:1 :: binaryOp.invalid :: Binary operation "+" between \'str\' and 1 results in an error.'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'inc/a.latte',
						"{include 'b.latte', y => 'str'}\n",
					),
					'expect' => ['inc/c.latte:1 :: variable.undefined :: Undefined variable: $x'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('IncControl.php', $this->controlSource('IncControl', null, 'inc/a.latte'));
				$scenario->write('inc/a.latte', "{include 'b.latte', x => 1}\n");
				$scenario->write('inc/b.latte', "{include 'c.latte'}\n");
				$scenario->write('inc/c.latte', "{\$x + 1}\n");
			},
		);
	}

	/** The run after the one that analysed a sees the captures the writer stored for a. */
	public function testTheIncluderReadsItsOwnNarrowingSlice(): void
	{
		$storePath = TempDirectory::inProject('latte-inval-own-slice');
		$this->setParameter('orisai.nette.latte.narrowing.storePath', $storePath);
		$scenario = $this->newScenario('own-slice');

		try {
			$this->seed($scenario);
			$scenario->write('inc/a.latte', "{include 'b.latte', x => strtoupper('a')}\n");
			$scenario->write('inc/b.latte', "{varType int \$x}\n{\$x}\n");

			$mismatch = 'inc/a.latte:1 :: orisai.nette.latte.includeTypeMismatch :: Variable $x provided as string '
				. 'does not match declared type int in \'' . $scenario->projectRelative('inc/b.latte') . '\'.';

			$this->assertSettled($scenario, $this->withOrphans(['a', 'b'], [$mismatch]), 'seed');

			$scenario->write('inc/a.latte', "{include 'b.latte', x => strlen('a')}\n");
			$this->assertSettled($scenario, $this->withOrphans(['a', 'b']), 'step 0');

			$scenario->write('inc/a.latte', "{include 'b.latte', x => strtoupper('a')}\n");
			$this->assertSettled($scenario, $this->withOrphans(['a', 'b'], [$mismatch]), 'step 1');
		} finally {
			$scenario->cleanup();
			FileSystem::delete($storePath);
		}
	}

	/**
	 * @param list<string> $expected
	 */
	private function assertSettled(InvalidationScenario $scenario, array $expected, string $step): void
	{
		$warm = $scenario->settle();
		$cold = $scenario->cold();

		self::assertSame($cold->getErrorText(), $warm->getErrorText(), "$step: cold == warm");
		self::assertSame(
			implode("\n", $expected),
			$warm->getErrorText(),
			"$step: the settled state must be the stated one",
		);
	}

	/**
	 * @param list<string> $templates
	 * @param list<string> $errors
	 * @return list<string>
	 */
	private function withOrphans(array $templates, array $errors = []): array
	{
		foreach ($templates as $template) {
			$errors[] = 'inc/' . $template . '.latte:1 :: orisai.nette.latte.orphanTemplate :: '
				. 'No analysable render, include or layout path reaches this template file.';
		}

		sort($errors);

		return $errors;
	}

}
