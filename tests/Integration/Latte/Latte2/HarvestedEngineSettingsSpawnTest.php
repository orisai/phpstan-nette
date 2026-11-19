<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte2;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;

// The project engine's content type and its parser's default syntax are what a template compiles under; the
// template's own {syntax} still switches it, as Latte lets it.
/**
 * @group latte2
 */
final class HarvestedEngineSettingsSpawnTest extends BaseTestCase
{

	public function testTheEnginesContentTypeAndSyntaxApply(): void
	{
		$project = ScratchProject::create('harvested-engine-settings-latte2');
		try {
			$project->write('src/double.latte', <<<'LATTE'
{{varType int $i}}
{{$i->length}}
{$notATag} <div n:if="$notAVariable">text</div>

LATTE);
			$project->write('src/switched.latte', <<<'LATTE'
{{syntax latte}}
{varType int $i}
{$i->length}
{{/syntax}}

LATTE);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'orisai' => ['nette' => ['latte' => [
						'enabled' => true,
						'engineLoader' => __DIR__ . '/Fixtures/engine-loader-text-double.php',
					]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier'];
		}

		sort($findings);
		self::assertSame(['double.latte:2 property.nonObject', 'switched.latte:3 property.nonObject'], $findings);
	}

}
