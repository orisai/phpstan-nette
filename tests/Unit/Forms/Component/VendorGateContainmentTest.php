<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function preg_match;
use function trim;
use const PHP_BINARY;

/**
 * The vendor line of ContainerModel's vendor shapes is drawn from the project's paths, not the CLI-narrowed analysed
 * paths: a single-file run answers as a full run does.
 */
final class VendorGateContainmentTest extends BaseTestCase
{

	public function testSingleFileRunDoesNotResolveANonCliListedAncestorMoreCloselyThanAFullRun(): void
	{
		$file = __DIR__ . '/Fixtures/VendorGate/ChildControl.php';
		$isolated = IsolatedPhpstanConfig::create(
			__DIR__ . '/component-real.neon',
			[__DIR__ . '/Fixtures/VendorGate'],
		);

		try {
			$dumped = $this->dumpedTypeFor($isolated->getConfigPath(), $file);

			self::assertSame(
				'Nette\Forms\Controls\TextInput',
				$dumped,
				"a single-file run must not resolve BaseControl's createComponentForm (never CLI-listed "
					. 'here) any more precisely than a full run does — BaseControl.php is a project file under '
					. 'the config paths, not vendor code',
			);
		} finally {
			$isolated->cleanup();
		}
	}

	private function dumpedTypeFor(string $configFile, string $file): ?string
	{
		$root = dirname(__DIR__, 4);
		$process = new Process(
			[
				PHP_BINARY,
				$root . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				$file,
				'-c',
				$configFile,
				'--error-format=raw',
				'--no-progress',
				'--memory-limit=2048M',
			],
			$root,
		);
		$process->setTimeout(600.0);
		$process->run();
		$out = $process->getOutput() . $process->getErrorOutput();

		return preg_match('~Dumped type:\s*(.+)$~m', $out, $m) === 1 ? trim($m[1]) : null;
	}

}
