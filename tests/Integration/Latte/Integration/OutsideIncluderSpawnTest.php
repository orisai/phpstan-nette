<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

/**
 * An analysed template a template outside the analysed paths includes is reached with that site's variables.
 */
final class OutsideIncluderSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('outside-includer');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOutsideIncludeOfAnAnalysedTemplate(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{include '../shared/box.latte', b: 'x'}\n");
		$p->write(
			'shared/box.latte',
			"{var \$local = 1}\n{include '../src/boxPart.latte', a: 1, l: \$local}\n{include '../shared/inner.latte'}\n",
		);
		$p->write('shared/inner.latte', "{include '../src/innerPart.latte', c: 1}\n");
		$p->write('src/boxPart.latte', "{\$a->foo()}\n{\$b->bar()}\n{\$l}\n{\$undefined}\n");
		$p->write('src/innerPart.latte', "{\$b->bar()}\n{\$c->baz()}\n{\$l}\n");

		self::assertSame(
			[
				'boxPart.latte:1 method.nonObject Cannot call method foo() on int.',
				'boxPart.latte:2 method.nonObject Cannot call method bar() on string.',
				'boxPart.latte:4 variable.undefined Undefined variable: $undefined',
				'innerPart.latte:1 method.nonObject Cannot call method bar() on string.',
				'innerPart.latte:2 method.nonObject Cannot call method baz() on int.',
				'innerPart.latte:3 variable.undefined Undefined variable: $l',
			],
			$this->analyse(),
		);
	}

	public function testOutsideLayoutOfAnAnalysedTemplate(): void
	{
		$p = $this->project;
		$p->write('shared/@layout.latte', "{include '../src/part.latte', a: 1}\n{include #content}\n");
		$p->write('src/page.latte', "{layout '../shared/@layout.latte'}\n{var \$b = 'x'}\n{block content}{/block}\n");
		$p->write('src/part.latte', "{\$a->foo()}\n{\$b->bar()}\n{\$undefined}\n");

		self::assertSame(
			[
				'part.latte:1 method.nonObject Cannot call method foo() on int.',
				'part.latte:2 method.nonObject Cannot call method bar() on string.',
				'part.latte:3 variable.undefined Undefined variable: $undefined',
			],
			$this->analyse(),
		);
	}

	public function testOutsideExtenderOfAnAnalysedLayout(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{include '../shared/child.latte', a: 1}\n");
		$p->write('shared/child.latte', "{layout '../src/layout.latte'}\n{block content}{/block}\n");
		$p->write('src/layout.latte', "{\$a->foo()}\n{include #content}\n{include #nope}\n");

		self::assertSame(
			[
				'layout.latte:1 method.nonObject Cannot call method foo() on int.',
				"layout.latte:3 orisai.nette.latte.unknownBlock Block 'nope' is not reachable from 'src/layout.latte'.",
			],
			$this->analyse(),
		);
	}

	public function testOutsideIncluderNoAnalysedTemplateReaches(): void
	{
		$p = $this->project;
		$p->write('shared/lone.latte', "{include '../src/lonePart.latte', a: 1}\n");
		$p->write('src/lonePart.latte', "{\$a}\n");

		self::assertSame(['lonePart.latte:1 variable.undefined Undefined variable: $a'], $this->analyse());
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
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
