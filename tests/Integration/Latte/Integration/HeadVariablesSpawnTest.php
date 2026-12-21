<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;
use function strpos;

/** The variables a template's head assigns are defined in its blocks, as Latte hands them the head's variables. */
final class HeadVariablesSpawnTest extends BaseTestCase
{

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
