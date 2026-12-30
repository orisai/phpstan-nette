<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DisabledSandbox;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;
use function strpos;

/**
 * The main body of a template declaring `{parameters}` sees only the declared parameters, whatever edge reaches it;
 * its blocks see the template's parameters, as Latte runs them.
 */
final class ParametersEdgeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('parameters-edge');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnIncludedFile(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include 'part.latte', y: 'a'}\n");
		$p->write(
			'src/part.latte',
			"{parameters string \$y}\n{\$o}\n{\$y}\n{block b}{\$o}{/block}\n{define d}{\$o}{/define}\n{include d}\n"
			. "{include 'plain.latte'}\n",
		);
		$p->write('src/plain.latte', "{\$o}\n{\$y}\n");

		self::assertSame(['part.latte:2 variable.undefined Undefined variable: $o'], $this->analyse());
	}

	public function testABlockIncludedFromAFile(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include b from 'part.latte', y: 'a'}\n");
		$p->write('src/part.latte', "{parameters string \$y}\n{\$o}\n{define b}{\$o}{\$y}{/define}\n");

		self::assertSame(['part.latte:2 variable.undefined Undefined variable: $o'], $this->analyse());
	}

	public function testALayout(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include 'child.latte', y: 'a'}\n");
		$p->write(
			'src/child.latte',
			"{parameters string \$y}\n{layout 'layout.latte'}\n{var \$cl = 1}\n{block content}{\$o}{\$y}{/block}\n",
		);
		$p->write('src/layout.latte', "{\$o}\n{\$y}\n{\$cl}\n{include content}\n");

		self::assertSame(
			[
				'child.latte:4 variable.undefined Undefined variable: $o',
				'layout.latte:1 variable.undefined Undefined variable: $o',
			],
			$this->analyse(),
		);
	}

	public function testALayoutDeclaringParameters(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include 'child.latte'}\n");
		$p->write('src/child.latte', "{layout 'layout.latte'}\n{var \$y = 'a'}\n{block content}{\$o}{/block}\n");
		$p->write(
			'src/layout.latte',
			"{parameters string \$y}\n{\$o}\n{\$y}\n{include content}\n{block side}{\$o}{/block}\n",
		);

		self::assertSame(['layout.latte:2 variable.undefined Undefined variable: $o'], $this->analyse());
	}

	public function testAnImport(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include 'importer.latte', y: 'a'}\n");
		$p->write('src/importer.latte', "{parameters string \$y}\n{import 'blocks.latte'}\n{\$o}\n{include ib}\n");
		$p->write('src/blocks.latte', "{parameters string \$y}\n{\$o}\n{define ib}{\$o}{\$y}{/define}\n");

		self::assertSame(
			[
				'blocks.latte:2 variable.undefined Undefined variable: $o',
				'importer.latte:3 variable.undefined Undefined variable: $o',
			],
			$this->analyse(),
		);
	}

	public function testAnEmbed(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{embed 'card.latte', y: 'a'}{/embed}\n");
		$p->write('src/card.latte', "{parameters string \$y}\n{\$o}\n{\$y}\n");

		self::assertSame(['card.latte:2 variable.undefined Undefined variable: $o'], $this->analyse());
	}

	public function testASandbox(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{sandbox 'card.latte', y: 'a'}\n");
		$p->write('src/card.latte', "{parameters string \$y}\n{\$o}\n{\$y}\n{block b}{\$y}{/block}\n");

		self::assertSame(
			['card.latte:2 variable.undefined Undefined variable: $o', ...DisabledSandbox::findingAt('page.latte:2')],
			$this->analyse(),
		);
	}

	public function testAParameterWithADefaultIsNotRequired(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{include 'card.latte'}\n");
		$p->write('src/card.latte', "{parameters string \$y = 'a', int \$n}\n{\$y}{\$n}\n");

		self::assertSame(
			[
				"page.latte:1 orisai.nette.latte.includeMissingVariable Include target 'src/card.latte' requires variable"
					. ' $n (int) that is not provided and has no default.',
			],
			$this->analyse(),
		);
	}

	public function testATemplateTypeDoesNotRestrict(): void
	{
		$p = $this->project;
		$p->write(
			'src/Card.php',
			"<?php declare(strict_types = 1);\n\nfinal class Card\n{\n\n\tpublic string \$y = '';\n\n}\n",
		);
		$p->write('src/page.latte', "{varType string \$o}\n{include 'card.latte', y: 'a'}\n");
		$p->write('src/card.latte', "{templateType Card}\n{\$o}\n{\$y}\n");

		self::assertSame([], $this->analyse());
	}

	public function testARenderOfAControl(): void
	{
		$p = $this->project;
		$p->write('src/WidgetControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class WidgetControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->o = 'x';
		$this->template->y = 'y';
		$this->template->render(__DIR__ . '/widget.latte');
	}

}

PHP);
		$p->write(
			'src/widget.latte',
			"{parameters string \$y}\n{\$o}\n{\$control->getName()}\n{\$y}\n{block b}{\$o}{\$control->getName()}{/block}\n",
		);

		self::assertSame(
			[
				'widget.latte:2 variable.undefined Undefined variable: $o',
				'widget.latte:3 variable.undefined Undefined variable: $control',
			],
			$this->analyse(true),
		);
	}

	public function testAnOutsideIncluder(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{varType string \$o}\n{include '../shared/box.latte'}\n");
		$p->write('shared/box.latte', "{include '../src/part.latte', y: 'a'}\n");
		$p->write('src/part.latte', "{parameters string \$y}\n{\$o}\n{\$y}\n");

		self::assertSame(['part.latte:2 variable.undefined Undefined variable: $o'], $this->analyse());
	}

	/**
	 * @return list<string>
	 */
	private function analyse(bool $discovery = false): array
	{
		$latte = ['enabled' => true];
		if ($discovery) {
			$latte['discovery'] = ['enabled' => true, 'storePath' => $this->project->path('discovery')];
		}

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'phpVersion' => 80100,
				'orisai' => ['nette' => ['latte' => $latte]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos($message['identifier'] ?? '', 'shipmonk.') === 0) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
