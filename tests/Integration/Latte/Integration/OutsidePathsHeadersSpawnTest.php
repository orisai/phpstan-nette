<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

// A template outside the analysed paths that an analysed one includes, extends, imports or embeds is read for its
// header - its parameters, its varTypes, its blocks and their parameters -, never analysed itself; one PHPStan's
// excludePaths leave out of scanning is not read at all, and one excluded from analysing only stays an include target. A package's template is one outside the paths.
final class OutsidePathsHeadersSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('outside-paths-headers');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOutsideHeadersAreContracts(): void
	{
		$p = $this->project;
		$p->write('shared/part.latte', "{parameters string \$a}\n{\$a}{\$undefinedInside}\n");
		$p->write(
			'shared/@layout.latte',
			"{import 'blocks.latte'}\n{define helper, int \$n}{\$n}{/define}\n{include #content}\n",
		);
		$p->write('shared/blocks.latte', "{define blk, int \$a}{\$a}{/define}\n");
		$p->write('shared/emb.latte', "{varType string \$a}\n{block x}{/block}\n");
		$p->write(
			'src/include.latte',
			"{include '../shared/part.latte', a: 1}\n{include '../shared/part.latte'}\n{include '../shared/part.latte', a: 'x'}\n",
		);
		$p->write(
			'src/layout.latte',
			"{layout '../shared/@layout.latte'}\n{block content}{include helper, n: 'x'}{include helper, n: 1}{include blk, a: 'x'}{/block}\n",
		);
		$p->write(
			'src/import.latte',
			"{import '../shared/blocks.latte'}\n{include blk, a: 'x'}\n{include blk, a: 1}\n{include nope}\n",
		);
		$p->write(
			'src/embed.latte',
			"{embed '../shared/emb.latte', a: 1}{/embed}\n{embed '../shared/emb.latte', a: 'x'}{/embed}\n",
		);
		$p->write('src/scanExcluded/part.latte', "{parameters string \$a}\n");
		$p->write('src/analyseExcluded/part.latte', "{parameters string \$a}\n{\$undefinedInside}\n");
		$p->write(
			'src/excluded.latte',
			"{include 'scanExcluded/part.latte', a: 1}\n{include 'analyseExcluded/part.latte', a: 1}\n",
		);
		$p->write('packages/pkg/tpl.latte', "{parameters string \$a}\n");
		$p->write(
			'src/package.latte',
			"{include '../packages/pkg/tpl.latte', a: 1}\n{include '../packages/pkg/absent.latte', a: 1}\n",
		);

		self::assertSame(
			[
				"embed.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$a provided as int does not match declared type string in 'shared/emb.latte'.",
				"excluded.latte:1 orisai.nette.latte.unknownInclude Include target 'src/scanExcluded/part.latte' is excluded from the analysis.",
				"excluded.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$a provided as int does not match declared type string in 'src/analyseExcluded/part.latte'.",
				"import.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$a provided as string does not match declared type int in 'shared/blocks.latte#blk'.",
				"import.latte:4 orisai.nette.latte.possiblyUnknownBlock Block 'nope' might not exist. | It is not reachable from 'src/import.latte', and no include, layout or renderer reaches the template, so the template rendering it is unknown.",
				"include.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$a provided as int does not match declared type string in 'shared/part.latte'.",
				"include.latte:2 orisai.nette.latte.includeMissingVariable Include target 'shared/part.latte' requires variable \$a (string) that is not provided and has no default.",
				"layout.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$a provided as string does not match declared type int in 'shared/blocks.latte#blk'.",
				"layout.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$n provided as string does not match declared type int in 'shared/@layout.latte#helper'.",
				"package.latte:1 orisai.nette.latte.includeTypeMismatch Variable \$a provided as int does not match declared type string in 'packages/pkg/tpl.latte'.",
				"package.latte:2 orisai.nette.latte.unknownInclude Include target 'packages/pkg/absent.latte' does not exist.",
			],
			$this->analyse(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'phpVersion' => 80100,
				'excludePaths' => [
					'analyse' => [$this->project->path('src/analyseExcluded')],
					'analyseAndScan' => [$this->project->path('src/scanExcluded')],
				],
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
