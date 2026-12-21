<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function basename;
use function dirname;
use function sort;

/**
 * Editing, creating or deleting a template outside the analysed paths re-analyses exactly the templates reading its
 * header.
 */
final class OutsideHeaderInvalidationTest extends LatteInvalidationMatrixCase
{

	public function testAnOutsideHeaderEditReanalysesItsReadersOnly(): void
	{
		$mismatch = static fn (InvalidationScenario $scenario): string => 'inc/a.latte:1 :: orisai.nette.latte.includeTypeMismatch'
			. " :: Variable \$a provided as int does not match declared type string in '"
			. self::outside($scenario, 'part.latte') . "'.";
		$blockMismatch = static fn (InvalidationScenario $scenario): string => 'inc/c.latte:2 :: orisai.nette.latte.includeTypeMismatch'
			. " :: Variable \$n provided as string does not match declared type int in '"
			. self::outside($scenario, 'blocks.latte') . "#blk'.";
		$unknown = static fn (InvalidationScenario $scenario): string => 'inc/a.latte:1 :: orisai.nette.latte.unknownInclude'
			. " :: Include target '" . self::outside($scenario, 'part.latte') . "' does not exist.";

		$this->assertScenario(
			'outside-header',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeOutside(
						$scenario,
						'part.latte',
						"{parameters int \$a}\n{\$a}\n",
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::withOrphans(
						['a', 'b', 'c', 'd'],
						[$blockMismatch($scenario)],
					),
					'reanalysed' => ['inc/a.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeOutside(
						$scenario,
						'part.latte',
						"{parameters int \$a}\n{\$a} body\n",
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::withOrphans(
						['a', 'b', 'c', 'd'],
						[$blockMismatch($scenario)],
					),
					'reanalysed' => ['inc/a.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => FileSystem::delete(
						$scenario->getScratchDir() . '/shared/part.latte',
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::withOrphans(
						['a', 'b', 'c', 'd'],
						[$unknown($scenario), $blockMismatch($scenario)],
					),
					'reanalysed' => ['inc/a.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeOutside(
						$scenario,
						'part.latte',
						"{parameters string \$a}\n{\$a}\n",
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::withOrphans(
						['a', 'b', 'c', 'd'],
						[$mismatch($scenario), $blockMismatch($scenario)],
					),
					'reanalysed' => ['inc/a.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeOutside(
						$scenario,
						'blocks.latte',
						"{define blk, string \$n}{\$n}{/define}\n",
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::withOrphans(
						['a', 'b', 'c', 'd'],
						[$mismatch($scenario)],
					),
					'reanalysed' => ['inc/b.latte', 'inc/c.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				self::writeOutside($scenario, 'part.latte', "{parameters string \$a}\n{\$a}\n");
				self::writeOutside($scenario, 'layout.latte', "{import 'blocks.latte'}\n{include #content}\n");
				self::writeOutside($scenario, 'blocks.latte', "{define blk, int \$n}{\$n}{/define}\n");
				$scenario->write('inc/a.latte', "{include '../../shared/part.latte', a: 1}\n");
				$scenario->write('inc/b.latte', "{layout '../../shared/layout.latte'}\n{block content}{/block}\n");
				$scenario->write('inc/c.latte', "{import 'b.latte'}\n{include blk, n: 'x'}\n");
				$scenario->write('inc/d.latte', "{include 'c.latte'}\n");
			},
			static fn (InvalidationScenario $scenario): array => self::withOrphans(
				['a', 'b', 'c', 'd'],
				[$mismatch($scenario), $blockMismatch($scenario)],
			),
		);
	}

	public function testAnOutsideIncluderEditReanalysesTheTemplatesItIncludes(): void
	{
		$onInt = 'inc/p.latte:1 :: method.nonObject :: Cannot call method foo() on int.';
		$box = static fn (string $value): callable => static fn (InvalidationScenario $scenario) => self::writeOutside(
			$scenario,
			'box.latte',
			"{include '../" . basename($scenario->getSourceDir()) . "/inc/p.latte', x: " . $value . "}\n",
		);

		$this->assertScenario(
			'outside-includer',
			[
				[
					'mutate' => $box("'a'"),
					'expect' => ['inc/p.latte:1 :: method.nonObject :: Cannot call method foo() on string.'],
					'reanalysed' => ['inc/p.latte', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => FileSystem::delete(
						$scenario->getScratchDir() . '/shared/box.latte',
					),
					'expect' => static fn (InvalidationScenario $scenario): array => [
						'inc/p.latte:1 :: orisai.nette.latte.orphanTemplate :: '
							. 'No analysable render, include or layout path reaches this template file.',
						"shared.latte:1 :: orisai.nette.latte.unknownInclude :: Include target '"
							. self::outside($scenario, 'box.latte') . "' does not exist.",
					],
					'reanalysed' => ['inc/p.latte', 'shared.latte'],
				],
				[
					'mutate' => $box('1'),
					'expect' => [$onInt],
					'reanalysed' => ['inc/p.latte', 'shared.latte'],
				],
			],
			static function (InvalidationScenario $scenario) use ($box): void {
				$box('1')($scenario);
				$scenario->write('shared.latte', "{include '../shared/box.latte'}\n");
				$scenario->write('inc/p.latte', "{\$x->foo()}\n");
			},
			[$onInt],
		);
	}

	private static function outside(InvalidationScenario $scenario, string $file): string
	{
		return dirname($scenario->projectRelative('x'), 2) . '/shared/' . $file;
	}

	private static function writeOutside(InvalidationScenario $scenario, string $file, string $content): void
	{
		FileSystem::write($scenario->getScratchDir() . '/shared/' . $file, $content);
	}

	/**
	 * @param list<string> $templates
	 * @param list<string> $errors
	 * @return list<string>
	 */
	private static function withOrphans(array $templates, array $errors): array
	{
		foreach ($templates as $template) {
			$errors[] = 'inc/' . $template . '.latte:1 :: orisai.nette.latte.orphanTemplate :: '
				. 'No analysable render, include or layout path reaches this template file.';
		}

		sort($errors);

		return $errors;
	}

}
