<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Composer\InstalledVersions;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function version_compare;

// Since Latte 3.1.11 the loop tags ({first}, {last}, {sep}, {skipIf}, {iterateWhile}, a {foreach}'s {else}) call the
// internal iterator, so a template overwriting $iterator keeps them working; only the template's own mistake is
// reported.
/**
 * @group latte31
 */
final class LoopTagsIteratorSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		if (version_compare((string) InstalledVersions::getVersion('latte/latte'), '3.1.11', '<')) {
			self::markTestSkipped('Before Latte 3.1.11 the loop tags call $iterator, which the template overwrites.');
		}

		$this->project = ScratchProject::create('loop-tags-iterator');
	}

	protected function tearDown(): void
	{
		if (isset($this->project)) {
			$this->project->cleanup();
		}

		parent::tearDown();
	}

	public function testTheLoopTagsDoNotReadAnOverwrittenIterator(): void
	{
		$this->project->write(
			'src/loop.latte',
			FileSystem::read(__DIR__ . '/Fixtures/loop-tags-iterator.latte'),
		);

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
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier']
				. ' ' . $message['message'];
		}

		self::assertSame([
			'loop.latte:6 property.nonObject Cannot access property $name on int<min, 5>.',
		], $findings);
	}

}
