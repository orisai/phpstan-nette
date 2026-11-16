<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Closure;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sort;

// Edits on the Latte side only: a template's own declarations, and the include, extends, embed,
// import and block edges between templates. No renderer reaches the decl/ templates, so each of
// them is an orphan; the orphan findings are stable across every step.
final class DeclarationInvalidationTest extends LatteInvalidationMatrixCase
{

	public function testIncludeTargetParametersRetypedRemovedAndRestored(): void
	{
		$mismatch = static fn (InvalidationScenario $scenario): array => self::orphans(
			['includer', 'target'],
			['decl/includer.latte:1 :: orisai.nette.latte.includeTypeMismatch :: Variable $s provided as int does not match'
				. " declared type string in '" . $scenario->projectRelative('decl/target.latte') . "'."],
		);

		$this->assertScenario(
			'decl-parameters',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/target.latte',
						"{parameters int \$s}\n{\$s}\n",
					),
					'expect' => self::orphans(['includer', 'target']),
					'reanalysed' => ['decl/includer.latte', 'decl/target.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/target.latte',
						"{\$s}\n",
					),
					'expect' => self::orphans(['includer', 'target']),
					'reanalysed' => ['decl/target.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/target.latte',
						"{parameters string \$s}\n{\$s}\n",
					),
					'expect' => $mismatch,
					'reanalysed' => ['decl/includer.latte', 'decl/target.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('decl/includer.latte', "{include 'target.latte', s => 1}\n");
				$scenario->write('decl/target.latte', "{parameters string \$s}\n{\$s}\n");
			},
			$mismatch,
		);
	}

	public function testVarAndVarTypeEditedRemovedInTheTemplate(): void
	{
		$this->assertScenario(
			'decl-var',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/local.latte',
						"{var \$x = 'a'}\n{=strlen(\$x)}\n",
					),
					'expect' => self::orphans(['local', 'vartype'], [self::strlenError('vartype')]),
					'reanalysed' => ['decl/local.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/vartype.latte',
						"{varType string \$z}\n{=strlen(\$z)}\n",
					),
					'expect' => self::orphans(['local', 'vartype']),
					'reanalysed' => ['decl/vartype.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/vartype.latte',
						"{=strlen(\$z)}\n",
					),
					'expect' => self::orphans(
						['local', 'vartype'],
						['decl/vartype.latte:1 :: variable.undefined :: Undefined variable: $z'],
					),
					'reanalysed' => ['decl/vartype.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('decl/local.latte', "{var \$x = 1}\n{=strlen(\$x)}\n");
				$scenario->write('decl/vartype.latte', "{varType int \$z}\n{=strlen(\$z)}\n");
			},
			self::orphans(['local', 'vartype'], [self::strlenError('local'), self::strlenError('vartype')]),
		);
	}

	public function testTemplateTypeChangedRemovedAndRestored(): void
	{
		$this->assertScenario(
			'decl-template-type',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'shared.latte',
						$this->templateFileSource(self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(
						self::BASE_TEMPLATE,
						'shared.latte',
						self::CONTROL,
						self::OTHER_TEMPLATE,
					)],
					'reanalysed' => ['shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'shared.latte',
						$this->templateFileSource(null),
					),
					'expect' => [],
					'reanalysed' => ['shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'shared.latte',
						$this->templateFileSource(self::BASE_TEMPLATE),
					),
					'expect' => [],
					'reanalysed' => ['shared.latte'],
				],
			],
		);
	}

	public function testImportedBlockRenamedRestoredRemovedAndImportDropped(): void
	{
		$this->assertScenario(
			'decl-blocks',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'blk/defs.latte',
						"{define crate}<b>box</b>{/define}\n",
					),
					'expect' => self::blockErrors(2),
					'reanalysed' => ['blk/defs.latte', 'blk/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'blk/defs.latte',
						"{define box}<b>box</b>{/define}\n",
					),
					'expect' => self::blockErrors(null),
					'reanalysed' => ['blk/defs.latte', 'blk/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'blk/defs.latte',
						"<p>none</p>\n",
					),
					'expect' => self::blockErrors(2),
					'reanalysed' => ['blk/defs.latte', 'blk/user.latte'],
				],
				[
					'mutate' => static function (InvalidationScenario $scenario): void {
						$scenario->write('blk/defs.latte', "{define box}<b>box</b>{/define}\n");
						$scenario->write('blk/user.latte', "{include box}\n{include 'part.latte'}\n");
					},
					'expect' => self::blockErrors(1),
					'reanalysed' => ['blk/defs.latte', 'blk/part.latte', 'blk/user.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedBlocks($scenario),
			self::blockErrors(null),
		);
	}

	public function testIncludedFileDeletedAndCreatedAgain(): void
	{
		$this->assertScenario(
			'decl-included-file',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('blk/part.latte'),
					'expect' => static fn (InvalidationScenario $scenario): array => self::orphans(
						['defs', 'user'],
						["blk/user.latte:3 :: orisai.nette.latte.unknownInclude :: Include target '"
							. $scenario->projectRelative('blk/part.latte') . "' does not exist."],
						'blk',
					),
					'reanalysed' => ['blk/defs.latte', 'blk/user.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'blk/part.latte',
						"<i>part</i>\n",
					),
					'expect' => self::blockErrors(null),
					'reanalysed' => ['blk/defs.latte', 'blk/part.latte', 'blk/user.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedBlocks($scenario),
			self::blockErrors(null),
		);
	}

	public function testIncludeRetargetedToAnotherTemplate(): void
	{
		$this->assertScenario(
			'decl-include-retarget',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'decl/includer.latte',
						"{include 'second.latte', s => 1}\n",
					),
					'expect' => self::orphans(
						['includer', 'target', 'second'],
						['decl/target.latte:1 :: variable.undefined :: Undefined variable: $s'],
					),
					'reanalysed' => ['decl/includer.latte', 'decl/second.latte', 'decl/target.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('decl/includer.latte', "{include 'target.latte', s => 1}\n");
				$scenario->write('decl/target.latte', "{\$s}\n");
				$scenario->write('decl/second.latte', "{\$s}\n");
			},
			self::orphans(
				['includer', 'target', 'second'],
				['decl/second.latte:1 :: variable.undefined :: Undefined variable: $s'],
			),
		);
	}

	public function testExtendsRetargetedAndBack(): void
	{
		$extendsOne = static fn (InvalidationScenario $scenario): array => self::extendsErrors($scenario, 'one');

		$this->assertScenario(
			'decl-extends',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ext/child.latte',
						"{extends 'two.latte'}\n{block content}{\$title}{/block}\n",
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::extendsErrors(
						$scenario,
						'two',
					),
					'reanalysed' => ['ext/child.latte', 'ext/one.latte', 'ext/two.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ext/child.latte',
						"{extends 'one.latte'}\n{block content}{\$title}{/block}\n",
					),
					'expect' => $extendsOne,
					'reanalysed' => ['ext/child.latte', 'ext/one.latte', 'ext/two.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ext/child.latte', "{extends 'one.latte'}\n{block content}{\$title}{/block}\n");
				$scenario->write('ext/one.latte', "{parameters string \$title}\n{include content}\n");
				$scenario->write('ext/two.latte', "{parameters int \$count}\n{include content}\n");
			},
			$extendsOne,
		);
	}

	public function testEmbedArgumentAndEmbeddedDeclarationChanged(): void
	{
		$mismatch = static fn (string $given, string $declared): Closure => static fn (InvalidationScenario $scenario): array => self::orphans(
			['emb', 'frame'],
			["ext/emb.latte:1 :: orisai.nette.latte.includeTypeMismatch :: Variable \$n provided as $given does not match"
				. " declared type $declared in '" . $scenario->projectRelative('ext/frame.latte') . "'."],
			'ext',
		);

		$this->assertScenario(
			'decl-embed',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ext/emb.latte',
						"{embed 'frame.latte', n => 1}{/embed}\n",
					),
					'expect' => self::orphans(['emb', 'frame'], [], 'ext'),
					'reanalysed' => ['ext/emb.latte', 'ext/frame.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ext/frame.latte',
						"{parameters string \$n}\n{\$n}\n",
					),
					'expect' => $mismatch('int', 'string'),
					'reanalysed' => ['ext/emb.latte', 'ext/frame.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ext/emb.latte', "{embed 'frame.latte', n => 'str'}{/embed}\n");
				$scenario->write('ext/frame.latte', "{parameters int \$n}\n{\$n}\n");
			},
			$mismatch('string', 'int'),
		);
	}

	private static function seedBlocks(InvalidationScenario $scenario): void
	{
		$scenario->write('blk/user.latte', "{import 'defs.latte'}\n{include box}\n{include 'part.latte'}\n");
		$scenario->write('blk/defs.latte', "{define box}<b>box</b>{/define}\n");
		$scenario->write('blk/part.latte', "<i>part</i>\n");
	}

	/**
	 * @return Closure(InvalidationScenario): list<string>
	 */
	private static function blockErrors(?int $unknownBoxLine): Closure
	{
		return static fn (InvalidationScenario $scenario): array => self::orphans(
			['defs', 'part', 'user'],
			$unknownBoxLine === null ? [] : [
				"blk/user.latte:$unknownBoxLine :: orisai.nette.latte.possiblyUnknownBlock :: Block 'box' might not exist. | It"
				. " is not reachable from '" . $scenario->projectRelative(
					'blk/user.latte',
				) . "', and no include, layout or"
				. ' renderer reaches the template, so the template rendering it is unknown.',
			],
			'blk',
		);
	}

	/**
	 * @return list<string>
	 */
	private static function extendsErrors(InvalidationScenario $scenario, string $layout): array
	{
		$unreached = $layout === 'one' ? 'two' : 'one';
		$requires = $layout === 'one' ? '$title (string)' : '$count (int)';

		return self::orphans(
			['child', 'one', 'two'],
			[
				"ext/child.latte:1 :: orisai.nette.latte.includeMissingVariable :: Include target '"
					. $scenario->projectRelative(
						"ext/$layout.latte",
					) . "' requires variable $requires that is not provided"
					. ' and has no default.',
				'ext/child.latte:2 :: variable.undefined :: Undefined variable: $title',
				"ext/$unreached.latte:2 :: orisai.nette.latte.possiblyUnknownBlock :: Block 'content' might not exist. | It is"
					. " not reachable from '" . $scenario->projectRelative(
						"ext/$unreached.latte",
					) . "', and no include, layout"
					. ' or renderer reaches the template, so the template rendering it is unknown.',
			],
			'ext',
		);
	}

	private static function strlenError(string $template): string
	{
		return "decl/$template.latte:2 :: argument.type :: Parameter #1 \$string of function strlen expects string, int given.";
	}

	/**
	 * @param list<string> $templates
	 * @param list<string> $errors
	 * @return list<string>
	 */
	private static function orphans(array $templates, array $errors = [], string $directory = 'decl'): array
	{
		foreach ($templates as $template) {
			$errors[] = "$directory/$template.latte:1 :: orisai.nette.latte.orphanTemplate :: "
				. 'No analysable render, include or layout path reaches this template file.';
		}

		sort($errors);

		return $errors;
	}

}
