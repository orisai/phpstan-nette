<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Closure;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sort;

// `{include block from 'file'}` makes the file an include target: an edit of the block's parameters, a rename, a
// deletion and a re-creation of the file re-analyse the includer and the file, a retargeting the files the edge
// leaves and reaches, and nothing else.
final class BlockFromInvalidationTest extends LatteInvalidationMatrixCase
{

	public function testTheFileOfABlockIncludeIsAnEdge(): void
	{
		$this->assertScenario(
			'block-from',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'from/defs.latte',
						"{define box, string \$n}{\$n}{/define}\n",
					),
					'expect' => self::errors(
						static fn (InvalidationScenario $scenario): array => [
							'from/user.latte:1 :: orisai.nette.latte.includeTypeMismatch :: Variable $n provided as int does not'
								. " match declared type string in '" . $scenario->projectRelative(
									'from/defs.latte',
								) . "#box'.",
						],
					),
					'reanalysed' => ['from/defs.latte', 'from/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'from/defs.latte',
						"{define crate, int \$n}{\$n}{/define}\n",
					),
					'expect' => self::errors(
						static fn (InvalidationScenario $scenario): array => [
							"from/user.latte:1 :: orisai.nette.latte.unknownBlock :: Block 'box' is not reachable from '"
								. $scenario->projectRelative('from/defs.latte') . "'.",
						],
					),
					'reanalysed' => ['from/defs.latte', 'from/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('from/defs.latte'),
					'expect' => self::errors(
						static fn (InvalidationScenario $scenario): array => [
							"from/user.latte:1 :: orisai.nette.latte.unknownInclude :: Include target '"
								. $scenario->projectRelative('from/defs.latte') . "' does not exist.",
						],
						['other', 'user'],
					),
					'reanalysed' => ['from/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'from/defs.latte',
						"{define box, int \$n}{\$n}{/define}\n",
					),
					'expect' => self::errors(static fn (InvalidationScenario $scenario): array => []),
					'reanalysed' => ['from/defs.latte', 'from/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'from/user.latte',
						"{include box from 'other.latte', n: 1}\n",
					),
					'expect' => self::errors(
						static fn (InvalidationScenario $scenario): array => [
							"from/user.latte:1 :: orisai.nette.latte.unknownBlock :: Block 'box' is not reachable from '"
								. $scenario->projectRelative('from/other.latte') . "'.",
						],
					),
					'reanalysed' => ['from/defs.latte', 'from/other.latte', 'from/user.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('from/user.latte', "{include box from 'defs.latte', n: 1}\n");
				$scenario->write('from/defs.latte', "{define box, int \$n}{\$n}{/define}\n");
				$scenario->write('from/other.latte', "<i>other</i>\n");
			},
			self::errors(static fn (InvalidationScenario $scenario): array => []),
		);
	}

	/**
	 * @param Closure(InvalidationScenario): list<string> $errors
	 * @param list<string> $templates
	 * @return Closure(InvalidationScenario): list<string>
	 */
	private static function errors(Closure $errors, array $templates = ['defs', 'other', 'user']): Closure
	{
		return static function (InvalidationScenario $scenario) use ($errors, $templates): array {
			$all = $errors($scenario);
			foreach ($templates as $template) {
				$all[] = "from/$template.latte:1 :: orisai.nette.latte.orphanTemplate :: "
					. 'No analysable render, include or layout path reaches this template file.';
			}

			sort($all);

			return $all;
		};
	}

}
