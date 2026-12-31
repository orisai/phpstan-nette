<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;
use function strpos;

/** The variables a template assigns before the place of a block are defined in it, as Latte hands the block all of them. */
final class HeadVariablesSpawnTest extends BaseTestCase
{

	private const SOME_WAYS = 'The template assigns it on some ways to the block only.';

	private const NO_HEAD = 'The head of the template assigns it, which Latte does not run for a template importing it or'
		. ' including its block.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('head-variables');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testATemplateExtendingALayout(): void
	{
		$p = $this->project;
		$p->write(
			'src/page.latte',
			"{layout 'layout.latte'}\n{var \$cl = 1}\n{var int \$n = 2}\n{block content}{\$cl}{\$n}{\$nope}{/block}\n",
		);
		$p->write('src/layout.latte', "{include content}\n");

		self::assertSame(['page.latte:4 variable.undefined Undefined variable: $nope'], $this->analyse());
	}

	public function testATemplateDeclaringParameters(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{include 'child.latte', y: 'a'}\n");
		$p->write(
			'src/child.latte',
			"{parameters string \$y}\n{layout 'layout.latte'}\n{var \$cl = 1}\n{block content}{\$cl}{\$y}{/block}\n",
		);
		$p->write('src/layout.latte', "{include content}\n");

		self::assertSame([], $this->analyse());
	}

	public function testATemplateWithoutALayout(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{var \$cl = 1}\n{block content}{\$cl}{/block}\n{define d}{\$cl}{/define}\n");

		self::assertSame([], $this->analyse());
	}

	public function testAVariableTheHeadAssignsOverridesAPassedOne(): void
	{
		$p = $this->project;
		$p->write('src/page.latte', "{include 'child.latte', cl: 'a'}\n");
		$p->write('src/child.latte', "{var \$cl = 1}\n{block content}{\$cl->foo()}{/block}\n");

		self::assertSame(
			[
				'child.latte:2 method.nonObject Cannot call method foo() on int.',
			],
			$this->analyse(),
		);
	}

	public function testVariablesAssignedAfterTheHead(): void
	{
		$this->project->write(
			'src/page.latte',
			"{block first}{/block}{var \$x = 1}\n"
			. "{block second}{\$x}{block nested}{\$x}{/block}{/block}\n"
			. "{foreach [1, 2] as \$i}{block row}{\$i}{/block}{/foreach}\n"
			. "{define item}{\$x}{/define}{include item}\n"
			. "{capture \$text}a{/capture}{block captured}{\$text}{/block}\n",
		);

		self::assertSame([], $this->analyse());
	}

	public function testVariablesAssignedOnSomeWaysToTheBlock(): void
	{
		$this->project->write(
			'src/page.latte',
			"{block twice}{\$x}{/block}{var \$x = 1}{include twice}\n"
			. "{if date('N') === '1'}{var \$y = 1}{/if}\n"
			. "{block conditional}{\$y}{/block}\n"
			. "{block before}{\$z}{/block}{var \$z = 1}\n",
		);

		self::assertSame(
			[
				'page.latte:1 variable.undefined Variable $x might not be defined. | ' . self::SOME_WAYS,
				'page.latte:3 variable.undefined Variable $y might not be defined. | ' . self::SOME_WAYS,
				'page.latte:4 variable.undefined Undefined variable: $z',
			],
			$this->analyse(),
		);
	}

	public function testAnIncludeOfABlockOfAnUnknownNameLeavesTheArgumentsOfOtherIncludesDefined(): void
	{
		$this->project->write(
			'src/page.latte',
			"{foreach [1, 2] as \$column}\n{var \$name = 'col-' . \$column}\n"
			. "{ifset #\$name}{include #\$name, extra => 1}{/ifset}\n{include head, column => \$column}\n{/foreach}\n"
			. "{foreach [1, 2] as \$key => \$row}\n{include val, row => \$row, key => \$key}\n{/foreach}\n"
			. "{include given, label => 'a'}\n"
			. "{define head}{\$column}{/define}\n"
			. "{define val}{\$key}{\$row}{\$extra}{\$nope}{/define}\n"
			. "{define given}{\$label}{/define}\n",
		);

		self::assertSame(
			[
				'page.latte:11 variable.undefined Undefined variable: $nope',
				'page.latte:11 variable.undefined Variable $extra might not be defined. | ' . self::SOME_WAYS,
				'page.latte:3 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
			],
			$this->analyse(),
		);
	}

	public function testAnArgumentOfAnIncludeReplacesTheTypeOfAnAssignedVariable(): void
	{
		$this->project->write(
			'src/page.latte',
			"{var \$x = 1}\n{include b, x => 'a'}\n{define b}{=strlen(\$x)}{/define}\n",
		);

		self::assertSame([], $this->analyse());
	}

	public function testAnArgumentOfAnIncludeLeavesAVariableOfTheRenderItsType(): void
	{
		$this->project->write(
			'src/page.latte',
			"{include 'child.latte', count: 1, name: 'a'}\n",
		);
		$this->project->write(
			'src/child.latte',
			"{include b, count => \$count}\n{include #\$name, name => 'b'}\n"
			. "{define b}{=strlen(\$count)}{=abs(\$name)}{/define}\n",
		);

		self::assertSame(
			[
				'child.latte:2 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'child.latte:3 argument.type Parameter #1 $num of function abs expects float|int, string given.',
				'child.latte:3 argument.type Parameter #1 $string of function strlen expects string, int given.',
			],
			$this->analyse(),
		);
	}

	public function testALayoutRendersTheBlockWithoutTheLaterVariables(): void
	{
		$this->project->write(
			'src/page.latte',
			"{layout 'layout.latte'}\n{block first}{/block}{var \$x = 1}\n{block content}{\$x}{/block}\n",
		);
		$this->project->write('src/layout.latte', "{include content}\n");

		self::assertSame(['page.latte:3 variable.undefined Undefined variable: $x'], $this->analyse());
	}

	public function testABlockAnotherTemplateRendersToo(): void
	{
		$this->project->write(
			'src/page.latte',
			"{block first}{/block}{var \$x = 1}\n{block shared}{\$x}{/block}\n",
		);
		$this->project->write('src/other.latte', "{include shared from 'page.latte'}\n");

		self::assertSame(
			['page.latte:2 variable.undefined Variable $x might not be defined. | ' . self::SOME_WAYS],
			$this->analyse(),
		);
	}

	public function testABlockOfAnImportedTemplateGetsNoHead(): void
	{
		$this->project->write(
			'src/blocks.latte',
			"{var \$m = 1}\n{define used}{\$m}{include inner}{/define}\n{define inner}{\$m}{/define}\n"
			. "{define unused}{\$m}{/define}\n{define own}{var \$m = 2}{\$m}{/define}\n{define given, int \$m}{\$m}{/define}\n",
		);
		$this->project->write(
			'src/page.latte',
			"{import 'blocks.latte'}\n{include used}{include own}{include given, 1}\n",
		);

		self::assertSame(
			[
				'blocks.latte:2 variable.undefined Variable $m might not be defined. | ' . self::NO_HEAD,
				'blocks.latte:3 variable.undefined Variable $m might not be defined. | ' . self::NO_HEAD,
			],
			$this->analyse(),
		);
	}

	public function testABlockIncludedFromItsFileGetsTheVariablesOfTheIncludingTemplate(): void
	{
		$this->project->write(
			'src/blocks.latte',
			"{var \$m = 1}\n{define k}{\$m}{/define}\n{define l}{\$m}{/define}\n",
		);
		$this->project->write(
			'src/page.latte',
			"{varType int \$m}\n{include k from 'blocks.latte'}\n",
		);
		$this->project->write('src/other.latte', "{include l from 'blocks.latte'}\n");

		self::assertSame(
			['blocks.latte:3 variable.undefined Variable $m might not be defined. | ' . self::NO_HEAD],
			$this->analyse(),
		);
	}

	public function testAHeadVariableAssignedAgainKeepsNoTypeInTheBlocks(): void
	{
		$this->project->write(
			'src/page.latte',
			"{var \$x = 'a'}\n{block first}{/block}{var \$x = 1}\n{block second}{=abs(\$x)}{/block}\n",
		);

		self::assertSame([], $this->analyse());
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
