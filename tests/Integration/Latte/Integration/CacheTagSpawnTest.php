<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;

/** The code a {cache} compiles to gives no finding of its own, its arguments are checked once. */
final class CacheTagSpawnTest extends BaseTestCase
{

	public function testOnlyTheArgumentsAreReported(): void
	{
		$project = ScratchProject::create('cache-tag');
		try {
			$project->write(
				'src/page.latte',
				"{var \$id = 1}\n{cache \$id, expire => '1 day'}a{/cache}\n{cache \$id->foo()}b{/cache}\n{cache}c{/cache}\n",
			);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'level' => 9,
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80100,
					'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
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

		self::assertSame(['3 method.nonObject Cannot call method foo() on int.'], $findings);
	}

}
