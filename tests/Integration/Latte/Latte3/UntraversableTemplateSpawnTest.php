<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;

/**
 * A template whose tree Latte cannot traverse ({switch} without a value on Latte 3.0) is reported and the other
 * templates are analysed.
 *
 * @group latte30
 */
final class UntraversableTemplateSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('untraversable-template');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheTemplateIsReportedAndTheRunGoesOn(): void
	{
		$this->project->write('src/includes.latte', "{include 'switch.latte'}\n{\$undefined}\n");
		$this->project->write('src/switch.latte', "\n{switch}{case true}a{default}b{/switch}\n");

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
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier'];
		}

		self::assertSame(
			['includes.latte:2 variable.undefined', 'switch.latte:2 orisai.nette.latte.parseError'],
			$findings,
		);
	}

}
