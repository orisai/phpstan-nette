<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;
use function strpos;

/** A template reached by several include sites is analysed once, with the union of what the sites pass. */
final class IncludeSitesUnionSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('include-sites-union');
		$this->project->write(
			'src/Classes.php',
			"<?php declare(strict_types = 1);\n\nclass A { public function a(): string { return ''; } }\n"
			. "class B { public function b(): string { return ''; } }\n",
		);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheTypesTheSitesPassAreJoined(): void
	{
		$p = $this->project;
		$p->write(
			'src/one.latte',
			"{varType string \$s}\n{varType A \$o}\n{include '_disc.latte', y: \$s}\n{include '_cls.latte', z: \$o}\n",
		);
		$p->write(
			'src/two.latte',
			"{varType bool \$b}\n{varType B \$o}\n{include '_disc.latte', y: \$b}\n{include '_cls.latte', z: \$o}\n",
		);
		$p->write('src/_disc.latte', "{if is_string(\$y)}{\$y|upper}{else}{\$y ? 1 : 0}{/if}\n");
		$p->write('src/_cls.latte', "{if \$z instanceof A}{\$z->a()}{else}{\$z->b()}{/if}\n");

		self::assertSame([], $this->analyse());
	}

	public function testAVariableOneSiteLeavesOutIsReportedAtAnUncheckedReadAndAtTheSite(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_def.latte', w: 1}\n");
		$p->write('src/two.latte', "\n{include '_def.latte'}\n");
		$p->write('src/_def.latte', "{ifset \$w}{\$w}{/ifset}\n{isset(\$w) ? 1 : 0}\n{\$w ?? 0}\n{\$w}\n");

		self::assertSame(
			[
				"_def.latte:4 variable.undefined Variable \$w might not be defined. | The {include} in 'src/two.latte' on"
					. " line 2 does not pass it, while the {include} in 'src/one.latte' on line 1 does.",
				"two.latte:2 orisai.nette.latte.includeMissingVariable Include target 'src/_def.latte' requires variable"
					. " \$w that is not provided. | 'src/_def.latte' reads it on line 4 without checking that it exists.",
			],
			$this->analyse(),
		);
	}

	public function testAVariableOneSiteLeavesOutIsNotReportedWhereTheTemplateChecksIt(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_def.latte', w: 1}\n");
		$p->write('src/two.latte', "{include '_def.latte'}\n");
		$p->write('src/_def.latte', "{ifset \$w}{\$w}{/ifset}\n{isset(\$w) ? 1 : 0}\n{\$w ?? 0}\n");

		self::assertSame([], $this->analyse());
	}

	public function testAVariableTheTemplateAssignsItself(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_only.latte', w: 1}\n");
		$p->write('src/two.latte', "{include '_only.latte'}\n");
		$p->write('src/_only.latte', "{var \$w = 2}\n{\$w}\n");

		self::assertSame([], $this->analyse());
	}

	public function testALayoutCheckingAVariableOneViewAssigns(): void
	{
		$p = $this->project;
		$p->write('src/v1.latte', "{layout '@layout.latte'}\n{var \$robots = 'noindex'}\n{block content}x{/block}\n");
		$p->write('src/v2.latte', "{layout '@layout.latte'}\n{block content}y{/block}\n");
		$p->write('src/@layout.latte', "{ifset \$robots}{\$robots}{/ifset}\n{include content}\n");

		self::assertSame([], $this->analyse());
	}

	public function testABlockFromAFileGetsWhatTheSitesOfThatBlockPass(): void
	{
		$p = $this->project;
		$p->write(
			'src/one.latte',
			"{include plain from 'blocks.latte', x: 1}\n{include other from 'blocks.latte'}\n"
			. "{include same from 'blocks.latte', x: 1}\n",
		);
		$p->write('src/two.latte', "{include same from 'blocks.latte'}\n");
		$p->write(
			'src/blocks.latte',
			"{define plain}{\$x}{/define}\n{define other}{/define}\n{define same}{\$x}{/define}\n",
		);

		self::assertSame(
			[
				"blocks.latte:3 variable.undefined Variable \$x might not be defined. | The {include} in 'src/two.latte'"
					. " on line 1 does not pass it, while the {include} in 'src/one.latte' on line 3 does.",
				"two.latte:1 orisai.nette.latte.includeMissingVariable Include target 'src/blocks.latte#same' requires"
					. " variable \$x that is not provided. | 'src/blocks.latte' reads it on line 3 without checking that it"
					. ' exists.',
			],
			$this->analyse(),
		);
	}

	public function testTwoSitesInOneIncluder(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_twice.latte', a: 1}\n{include '_twice.latte'}\n");
		$p->write('src/_twice.latte', "{\$a}\n");

		self::assertSame(
			[
				"_twice.latte:1 variable.undefined Variable \$a might not be defined. | The {include} in 'src/one.latte'"
					. " on line 2 does not pass it, while the {include} in 'src/one.latte' on line 1 does.",
				"one.latte:2 orisai.nette.latte.includeMissingVariable Include target 'src/_twice.latte' requires"
					. " variable \$a that is not provided. | 'src/_twice.latte' reads it on line 1 without checking that it"
					. ' exists.',
			],
			$this->analyse(),
		);
	}

	public function testADeclaredVariableIsCheckedOnlyAtTheSite(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{varType string \$s}\n{include '_typed.latte', y: \$s}\n");
		$p->write('src/two.latte', "{varType bool \$b}\n{include '_typed.latte', y: \$b}\n{include '_typed.latte'}\n");
		$p->write('src/_typed.latte', "{varType string|bool \$y}\n{if is_string(\$y)}{\$y|upper}{/if}\n");

		self::assertSame(
			[
				"two.latte:3 orisai.nette.latte.includeMissingVariable Include target 'src/_typed.latte' requires"
					. ' variable $y (string|bool) that is not provided and has no default.',
			],
			$this->analyse(),
		);
	}

	public function testALiteralTheOnlySitePassesIsExact(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_single.latte', p: true, m: 'add'}\n");
		$p->write('src/_single.latte', "{if \$p}yes{/if}\n{if \$m === 'edit'}edit{/if}\n");

		self::assertSame(
			[
				'_single.latte:1 if.alwaysTrue If condition is always true.',
				"_single.latte:2 identical.alwaysFalse Strict comparison using === between 'add' and 'edit' will always"
					. ' evaluate to false.',
			],
			$this->analyse(),
		);
	}

	public function testTheLiteralsOfTheSitesAreJoined(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_lit.latte', p: true, m: 'add', n: 1}\n");
		$p->write('src/two.latte', "{include '_lit.latte', p: false, m: 'edit', n: null}\n");
		$p->write(
			'src/_lit.latte',
			"{if \$p}yes{/if}\n{if \$m === 'edit'}edit{/if}\n{if \$n !== null}{\$n + 1}{/if}\n",
		);

		self::assertSame([], $this->analyse());
	}

	public function testADeclarationTypesALiteralTheOnlySitePasses(): void
	{
		$p = $this->project;
		$p->write('src/one.latte', "{include '_declared.latte', p: true}\n");
		$p->write('src/_declared.latte', "{varType bool \$p}\n{if \$p}yes{/if}\n");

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
