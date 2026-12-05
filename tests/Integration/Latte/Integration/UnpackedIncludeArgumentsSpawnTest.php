<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function preg_replace;
use function sort;
use function str_replace;

// Unpacked include arguments end to end, on every Latte line: a block's own parameters take what the unpacked shape
// proves by name (PHPStan checks the call on the include's line, as for a written argument), a key it might lack is
// left open (the parameter's default may apply), a shape key reaches an included file's variable, and arguments whose
// type proves no keys report nothing certain.
final class UnpackedIncludeArgumentsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('unpacked-include-arguments');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testUnpackedArgumentsReachBlocksAndFiles(): void
	{
		$this->project->write(
			'src/proven.latte',
			"{varType array{a: int, b: string, c?: int} \$args}\n{define blk, int \$a, string \$c = 'x'}{\$a}{\$c}{/define}\n"
				. "{include blk, ...\$args}\n"
				. "{include 'part.latte', ...\$args}\n",
		);
		$this->project->write(
			'src/mismatch.latte',
			"{varType array{a: string} \$args}\n{define blk, int \$a}{\$a}{/define}\n{include blk, ...\$args}\n",
		);
		$this->project->write(
			'src/open.latte',
			"{varType array<string, string> \$args}\n{define blk, int \$a}{\$a}{/define}\n{include blk, ...\$args}\n",
		);
		$this->project->write('src/part.latte', "{\$b|upper}\n");
		$this->project->write('src/written.latte', "{define blk, int \$a}{\$a}{/define}\n{include blk, a: 'x'}\n");

		self::assertSame(
			[
				'mismatch.latte:3 argument.type Parameter #2 $a of method LatteTpl_src_mismatch_latte::blockBlk() expects'
					. ' int, string given.',
				'mismatch.latte:3 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match'
					. " declared type int in 'src/mismatch.latte#blk'.",
				"open.latte:3 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/open.latte#blk'"
					. ' requires variable $a (int) that might not be provided. | This include unpacks $args (array<string,'
					. ' string>), whose keys are not known, and it has no default.',
				'written.latte:2 argument.type Parameter #1 $a of method LatteTpl_src_written_latte::blockBlk() expects'
					. ' int, string given.',
				'written.latte:2 orisai.nette.latte.includeTypeMismatch Variable $a provided as string does not match'
					. " declared type int in 'src/written.latte#blk'.",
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
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = (string) preg_replace(
				'~LatteTpl_(\w+)_[0-9a-f]{8}::~',
				'LatteTpl_$1::',
				str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
					. ' ' . $message['identifier'] . ' ' . $message['message'],
			);
		}

		sort($findings);

		return $findings;
	}

}
