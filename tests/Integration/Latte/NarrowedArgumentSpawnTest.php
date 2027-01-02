<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function in_array;
use function ksort;
use function sort;

/** With narrowing on, an argument is typed where its tag is and as Latte compiles it, and its errors are reported once. */
final class NarrowedArgumentSpawnTest extends BaseTestCase
{

	/** The writing of the store and the untyped block parameter the capture is for. */
	private const EXPECTED_ELSEWHERE = ['orisai.nette.latte.narrowingStoreChanged', 'missingType.parameter'];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('narrowed-argument');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testArgumentsAreReadInTheScopeOfTheirTag(): void
	{
		// Variables are assigned between the tags of one line
		$this->project->write(
			'src/page.latte',
			'{define row, $cell}{$cell}{/define}'
				. "{var \$first = 'a'}{include 'part.latte', label: (\$first|upper)}"
				. "{var \$second = 'b'}{include row, (\$second|upper)}"
				. "{include 'part.latte', label: \$missing}\n"
				. "{var \$numbers = [1, 2]}{foreach \$numbers as \$number}{include 'part.latte', label: \$number, same: 1}{/foreach}"
				. "{include 'part.latte', label: 'c', same: 1}\n"
				. "{var \$third = 'd'}{include 'part.latte', label: (\$third|upper)}\n",
		);
		$this->project->write('src/part.latte', "{\$label}\n");

		$messages = $this->analyse();
		$findings = [];
		foreach ($messages as $message) {
			if (!in_array($message['identifier'], self::EXPECTED_ELSEWHERE, true)) {
				$findings[] = basename($message['file']) . ' ' . $message['identifier'] . ' ' . $message['message'];
			}
		}

		sort($findings);
		self::assertSame(['page.latte variable.undefined Undefined variable: $missing'], $findings);

		$entries = $this->stored('args');
		self::assertSame([
			'src/page.latte#1#part.latte' => [],
			'src/page.latte#1#row' => ['cell' => 'string'],
			'src/page.latte#2#part.latte' => ['same' => '1'],
			'src/page.latte#3#part.latte' => ['label' => 'string'],
		], $entries);
	}

	/** The variables of an import are those the template is rendered with, whatever Latte compiles the import into. */
	public function testAnImportPassesWhatTheTemplateIsRenderedWith(): void
	{
		$this->project->write('src/root.latte', "{varType string \$name}\n{include 'page.latte', name: \$name}\n");
		$this->project->write(
			'src/page.latte',
			"{varType string \$name}\n{import 'blocks.latte'}\n{var \$later = 1}\n{include row}\n",
		);
		$this->project->write('src/blocks.latte', "{define row}{\$name}{/define}\n");

		$this->analyse();

		self::assertSame(['name' => 'string'], $this->stored('vars')['src/page.latte#2#blocks.latte'] ?? null);
	}

	/**
	 * @return list<array{file: string, line: int, identifier: string|null, message: string}>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'narrowing' => ['enabled' => true, 'storePath' => $this->project->path('store')],
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		return $result['messages'];
	}

	/**
	 * @param 'args'|'vars' $part
	 * @return array<string, array<string, string>>
	 */
	private function stored(string $part): array
	{
		$entries = [];
		foreach (Finder::findFiles('*.php')->from($this->project->path('store')) as $file) {
			/** @var array<string, array{args: array<string, string>, vars: array<string, string>}> $slice */
			$slice = require (string) $file;
			foreach ($slice as $site => $entry) {
				$entries[$site] = $entry[$part];
			}
		}

		ksort($entries);

		return $entries;
	}

}
