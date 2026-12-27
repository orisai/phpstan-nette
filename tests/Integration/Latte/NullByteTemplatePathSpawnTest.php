<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function sprintf;
use const SORT_NATURAL;

/**
 * A template path holding a null byte names no file: it is judged as any other missing template.
 */
final class NullByteTemplatePathSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('null-byte-path');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @param array<string, string> $files
	 * @param list<string> $expected
	 *
	 * @dataProvider provideCode
	 */
	public function testTheRunJudgesIt(array $files, array $expected): void
	{
		foreach ($files as $file => $code) {
			$this->project->write($file, $code);
		}

		$this->project->write('loader.php', <<<'PHP'
<?php declare(strict_types = 1);

$latte = new Latte\Engine();
$latte->addFilter('evaluated', eval('return static function (string $value): string { return $value; };'));

return $latte;

PHP);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'projectType' => 'closed',
				'excludePaths' => ['src/excluded/*'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'engineLoader' => $this->project->path('loader.php'),
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings, SORT_NATURAL);
		self::assertSame($expected, $findings);
	}

	/**
	 * @return Generator<string, array{array<string, string>, list<string>}>
	 */
	public static function provideCode(): Generator
	{
		$missing = static fn (string $path): array => [
			'3 orisai.nette.latte.templateMissing No template file found for Panel (tried: ' . $path . ').',
		];
		$opaque = [
			'9 orisai.nette.latte.fileDiscoveryOpaque Template file discovery is opaque. | setFile argument is not'
				. ' statically resolvable.',
		];

		yield 'literal' => [self::panel('"a\0b.latte"'), $missing("a\0b.latte")];

		yield 'under the directory' => [self::panel('__DIR__ . "/a\0b.latte"'), $missing("src/a\0b.latte")];

		yield 'computed by a method' => [
			self::panel('$this->file()', <<<'PHP'

	private function file(): string
	{
		return __DIR__ . "/a\0b.latte";
	}

PHP),
			$missing("src/a\0b.latte"),
		];

		yield 'directory of a pattern' => [self::panel('__DIR__ . "/a\0b/$name.latte"'), $opaque];

		yield 'name of a pattern, next to a template' => [
			self::panel('__DIR__ . "/a\0b$name.latte"') + ['src/other.latte' => "text\n"],
			$opaque,
		];

		yield 'view and layout' => [
			['src/APresenter.php' => <<<'PHP'
<?php declare(strict_types = 1);

final class APresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this->setView("a\0b");
		$this->setLayout("c\0d");
	}

}

PHP],
			[],
		];

		yield 'targets in a template, whose literal ones keep the escape as text' => [
			self::panel('__DIR__ . "/panel.latte"') + ['src/panel.latte' => <<<'LATTE'
{='a'|evaluated}
{include "i\0n.latte"}
{include "excluded/i\0n.latte"}
{foreach ["w\0", 'x'] as $part}{include "$part.latte"}{/foreach}

LATTE],
			[
				"2 orisai.nette.latte.unknownInclude Include target 'src/i\\0n.latte' does not exist.",
				"3 orisai.nette.latte.unknownInclude Include target 'src/excluded/i\\0n.latte' does not exist.",
				'4 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
			],
		];
	}

	/**
	 * @return array<string, string>
	 */
	private static function panel(string $file, string $members = ''): array
	{
		return [
			'src/Panel.php' => sprintf(<<<'PHP'
<?php declare(strict_types = 1);

final class Panel extends Nette\Application\UI\Control
{

	public function render(string $name = 'a'): void
	{
		$template = $this->getTemplate();
		$template->setFile(%s);
		$template->render();
	}
%s
}

PHP, $file, $members),
		];
	}

}
