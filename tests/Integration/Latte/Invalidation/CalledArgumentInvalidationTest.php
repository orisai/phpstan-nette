<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sort;

// An unpacked argument typed by a static helper's declared return reaches the template it is passed to, whose compiled
// code names no such class: it references the class, so editing the return re-analyses the includer and the included
// template, nothing else.
final class CalledArgumentInvalidationTest extends LatteInvalidationMatrixCase
{

	public function testADeclaredReturnEditReachesTheIncludedTemplate(): void
	{
		$this->setParameter('phpVersion', 80100);
		$this->assertScenario(
			'called-argument',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchArgs.php',
						self::argsClass('array{x: string}'),
					),
					'expect' => self::withOrphans(
						['c'],
						['inc/b.latte:1 :: binaryOp.invalid :: Binary operation "+" between string and 1 results in an error.'],
					),
					'reanalysed' => ['ScratchArgs.php', 'inc/a.latte', 'inc/b.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchArgs.php',
						self::argsClass('array{x: int}'),
					),
					'expect' => self::withOrphans(['c']),
					'reanalysed' => ['ScratchArgs.php', 'inc/a.latte', 'inc/b.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('IncControl.php', $this->controlSource('IncControl', null, 'inc/a.latte'));
				$scenario->write('ScratchArgs.php', self::argsClass('array{x: int}'));
				$scenario->write('inc/a.latte', "{include 'b.latte', ...ScratchArgs::args()}\n");
				$scenario->write('inc/b.latte', "{\$x + 1}\n");
				$scenario->write('inc/c.latte', "{\$y}\n");
			},
			self::withOrphans(['c']),
		);
	}

	private static function argsClass(string $return): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchArgs
{

	/** @return $return */
	public static function args(): array
	{
		throw new LogicException();
	}

}

PHP;
	}

	/**
	 * @param list<string> $templates
	 * @param list<string> $errors
	 * @return list<string>
	 */
	private static function withOrphans(array $templates, array $errors = []): array
	{
		foreach ($templates as $template) {
			$errors[] = 'inc/' . $template . '.latte:1 :: orisai.nette.latte.orphanTemplate :: '
				. 'No analysable render, include or layout path reaches this template file.';
		}

		sort($errors);

		return $errors;
	}

}
