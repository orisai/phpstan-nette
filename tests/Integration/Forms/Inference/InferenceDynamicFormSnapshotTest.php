<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\FormShapeTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function explode;
use function implode;
use function rtrim;
use function sort;
use function str_replace;
use const PHP_BINARY;

// A form built from configuration rows has an open shape: every forms rule and type on it, in every context, pinned
// as the full analysis reports it (dumped types and findings).
final class InferenceDynamicFormSnapshotTest extends FormShapeTestCase
{

	public function testADynamicFormDegradesToTheOpenTypesAndClaimsNothingCertainAboutItsFields(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$fixtures = dirname(__DIR__, 3) . '/Unit/Forms/Inference/Fixtures';
		$isolated = IsolatedPhpstanConfig::create($fixtures . '/integration-snapshot.neon');

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=max',
					'--error-format=raw',
					'-c',
					$isolated->getConfigPath(),
					$fixtures . '/DynamicForm.php',
				],
				$projectRoot,
			);
			$process->run();

			self::assertSame(
				$this->normalize(FileSystem::read($fixtures . '/DynamicForm.expected'), $projectRoot),
				$this->normalize($process->getOutput(), $projectRoot),
			);
		} finally {
			$isolated->cleanup();
		}
	}

	private function normalize(string $raw, string $projectRoot): string
	{
		$lines = [];
		foreach (explode("\n", str_replace($projectRoot . '/', '', $raw)) as $line) {
			$line = rtrim($line);
			if ($line !== '') {
				$lines[] = $line;
			}
		}

		sort($lines);

		return implode("\n", $lines) . "\n";
	}

}
