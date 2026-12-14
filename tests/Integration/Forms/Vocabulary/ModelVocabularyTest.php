<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Vocabulary;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function preg_match_all;
use const PHP_BINARY;

/**
 * The words a model says what is uncertain with (ModelVocabulary): maybe(), anyName() and unread(); what a model of a
 * first-party method adds for certain is certain.
 */
final class ModelVocabularyTest extends BaseTestCase
{

	public function testTheWords(): void
	{
		$root = dirname(__DIR__, 4);
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/Fixtures/vocabulary.neon');
		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'-c',
					$isolated->getConfigPath(),
					'--error-format=raw',
					'--no-progress',
					'--memory-limit=2048M',
				],
				$root,
			);
			$process->setTimeout(300.0);
			$process->run();
			preg_match_all('~:(\d+):Dumped type: (.*)$~m', $process->getOutput(), $matches);
		} finally {
			$isolated->cleanup();
		}

		self::assertSame(
			[
				'array{first: string, maybe?: string}',
				'array{first: string, looped?: string}',
				'array{first: string, ...<string, mixed>}',
				'array{first: string, ...<string, mixed>}',
			],
			$matches[2],
		);
	}

}
