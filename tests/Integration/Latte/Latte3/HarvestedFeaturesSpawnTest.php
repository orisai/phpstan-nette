<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;

// Latte 3.1's Feature::Dedent (structural indentation removed from paired tag content) and
// Feature::MigrationWarnings (attribute printers given a trailing flag) harvested from the project's engine: the
// template still analyses with its findings on its own lines.
/**
 * @group latte31
 */
final class HarvestedFeaturesSpawnTest extends BaseTestCase
{

	public function testDedentAndMigrationWarningsKeepTheFindingsOnTheirLines(): void
	{
		$project = ScratchProject::create('harvested-features');
		try {
			$project->write('src/features.latte', <<<'LATTE'
{varType int $i}
{varType string $s}
{if $i > 1}
	<div title="{$s}" n:attr="data-x => $i" class="{$i}">
		{$i|upper}
	</div>
{/if}

LATTE);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'orisai' => ['nette' => ['latte' => [
						'enabled' => true,
						'engineLoader' => dirname(
							__DIR__,
							3,
						) . '/Unit/Latte/Customs/Latte3/Fixtures/engine-loader-dedent-migration.php',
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
			$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		self::assertSame(
			['5 argument.type Parameter #1 $s of static method Latte\Essential\Filters::upper() expects string|Stringable|null, int<2, max> given.'],
			$findings,
		);
	}

}
