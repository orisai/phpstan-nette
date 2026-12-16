<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;

/**
 * A {define} parameter takes the type of its positional argument of an unpacked argument array.
 *
 * @group latte3
 */
final class BlockArgumentsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('block-arguments');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testUnpackedArgumentsBindTheParametersByPosition(): void
	{
		$this->project->write(
			'src/rows.latte',
			"{define row, int \$first, string \$second}{\$first}{\$second}{/define}\n"
			. "{include row, ...[5, 'x']}\n"
			. "{include row, ...['x', 5]}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'argument.type') {
				$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
			}
		}

		self::assertSame([
			'rows.latte:3 Parameter #1 $first of method LatteTpl_src_rows_latte_1bc3351f::blockRow() expects int, string given.',
			'rows.latte:3 Parameter #2 $second of method LatteTpl_src_rows_latte_1bc3351f::blockRow() expects string, int given.',
		], $findings);
	}


	public function testUnpackedListProvidesTheParameters(): void
	{
		$this->project->write(
			'src/rows.latte',
			"{define row, int \$first, string \$second}{\$first}{\$second}{/define}\n"
			. "{include row, ...[5, 'x']}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		self::assertSame([], $findings);
	}

}
