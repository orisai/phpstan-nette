<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

// `{include block from 'file'}` renders the named block of a new template of the file with the arguments and the
// includer's parameters: the file is an include target, the block's parameters a contract as for a local block, a
// block the file's own table (its blocks, imports and layouts) lacks unknown.
final class BlockFromIncludeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('block-from-include');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheBlockOfTheFileIsTheContract(): void
	{
		$p = $this->project;
		$p->write(
			'src/blocks.latte',
			"{import 'more.latte'}\n{define blk, int \$a}{\$a}{/define}\n{define plain}{\$x}{/define}\n",
		);
		$p->write('src/more.latte', "{define imported, string \$s}{\$s}{/define}\n");
		$p->write('src/lay.latte', "{layout 'base.latte'}\n{define child}{/define}\n");
		$p->write('src/base.latte', "{define fromBase, int \$n}{\$n}{/define}\n");
		$p->write('src/dyn.latte', "{var \$x = 'more.latte'}\n{import \$x}\n");
		$p->write(
			'src/user.latte',
			"{include blk from 'blocks.latte', a: 1}\n"
				. "{include #blk from 'blocks.latte', a: 'x'}\n"
				. "{include block blk from 'blocks.latte'}\n"
				. "{include blk from 'blocks.latte', 'x'}\n"
				. "{include plain from 'blocks.latte', x: 1}\n"
				. "{include imported from 'blocks.latte', s: 1}\n"
				. "{include nope from 'blocks.latte'}\n"
				. "{include fromBase from 'lay.latte', n: 'x'}\n"
				. "{include child from 'lay.latte'}\n"
				. "{include nope from 'dyn.latte'}\n"
				. "{include blk from 'absent.latte'}\n"
				. "{include blk from \$file}\n",
		);

		self::assertSame(
			[
				'dyn.latte:2 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				"user.latte:10 orisai.nette.latte.possiblyUnknownBlock Block 'nope' might not exist. | It is not reachable from 'src/dyn.latte', which takes blocks from a template known only at runtime.",
				"user.latte:11 orisai.nette.latte.unknownInclude Include target 'src/absent.latte' does not exist.",
				'user.latte:12 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'user.latte:12 variable.undefined Undefined variable: $file',
				"user.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$a provided as string does not match declared type int in 'src/blocks.latte#blk'.",
				"user.latte:3 orisai.nette.latte.includeMissingVariable Include target 'src/blocks.latte#blk' requires variable \$a (int) that is not provided and has no default.",
				"user.latte:6 orisai.nette.latte.includeTypeMismatch Variable \$s provided as int does not match declared type string in 'src/more.latte#imported'.",
				"user.latte:7 orisai.nette.latte.unknownBlock Block 'nope' is not reachable from 'src/blocks.latte'.",
				"user.latte:8 orisai.nette.latte.includeTypeMismatch Variable \$n provided as string does not match declared type int in 'src/base.latte#fromBase'.",
			],
			$this->analyse([]),
		);
	}

	public function testATargetOutsideThePathsIsReadForItsHeaderAndAnExcludedOneIsNot(): void
	{
		$p = $this->project;
		$p->write(
			'shared/blocks.latte',
			"{import 'more.latte'}\n{define blk, int \$a}{\$a}{\$undefinedInside}{/define}\n",
		);
		$p->write('shared/more.latte', "{define imported, string \$s}{\$s}{/define}\n");
		$p->write('src/scanExcluded/blocks.latte', "{define blk, int \$a}{\$a}{/define}\n");
		$p->write('src/analyseExcluded/blocks.latte', "{define blk, int \$a}{\$a}{\$undefinedInside}{/define}\n");
		$p->write(
			'src/user.latte',
			"{include blk from '../shared/blocks.latte', a: 'x'}\n"
				. "{include imported from '../shared/blocks.latte', s: 1}\n"
				. "{include nope from '../shared/blocks.latte'}\n"
				. "{include blk from 'scanExcluded/blocks.latte', a: 'x'}\n"
				. "{include blk from 'analyseExcluded/blocks.latte', a: 'x'}\n",
		);

		self::assertSame(
			[
				"user.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$a provided as string does not match declared type int in 'shared/blocks.latte#blk'.",
				"user.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$s provided as int does not match declared type string in 'shared/more.latte#imported'.",
				"user.latte:3 orisai.nette.latte.unknownBlock Block 'nope' is not reachable from 'shared/blocks.latte'.",
				"user.latte:4 orisai.nette.latte.unknownInclude Include target 'src/scanExcluded/blocks.latte' is excluded from the analysis.",
				"user.latte:5 orisai.nette.latte.includeTypeMismatch Variable \$a provided as string does not match declared type int in 'src/analyseExcluded/blocks.latte#blk'.",
			],
			$this->analyse([
				'analyse' => [$this->project->path('src/analyseExcluded')],
				'analyseAndScan' => [$this->project->path('src/scanExcluded')],
			]),
		);
	}

	/**
	 * @param array<string, list<string>> $excludePaths
	 * @return list<string>
	 */
	private function analyse(array $excludePaths): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'phpVersion' => 80100,
				'excludePaths' => $excludePaths,
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
