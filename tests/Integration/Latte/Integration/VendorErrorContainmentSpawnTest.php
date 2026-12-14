<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use const PHP_BINARY;

/**
 * A Latte error while the result cache fetches exported nodes, before PHPStan's error handler is installed, stays
 * contained, on a cold cache.
 *
 * @group latte2
 */
final class VendorErrorContainmentSpawnTest extends BaseTestCase
{

	public function testDeprecatedConstructNeverLeaksRawPhpWarningTextOnAColdSpawn(): void
	{
		$output = $this->spawn();

		self::assertStringNotContainsString(
			'Warning:',
			$output,
			'vendor Latte trigger_error() output must never reach stdout as raw PHP warning text',
		);
		self::assertStringNotContainsString(
			'Deprecated:',
			$output,
			'vendor Latte trigger_error() output must never reach stdout as raw PHP warning text',
		);
		self::assertStringNotContainsString('Internal error', $output);
	}

	public function testDeprecatedConstructStillSurfacesAsAnOrdinaryPhpstanFinding(): void
	{
		$output = $this->spawn();

		self::assertStringContainsString('Unnecessary n:ifcontent', $output);
	}

	private function spawn(): string
	{
		$projectRoot = dirname(__DIR__, 4);
		$isolated = LattePhpstanConfig::create(
			__DIR__ . '/Fixtures/integration.neon',
			[__DIR__ . '/Fixtures/deprecated-ifcontent.latte'],
		);

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=8',
					'--error-format=raw',
					'-c',
					$isolated->getConfigPath(),
				],
				$projectRoot,
			);
			$process->run();

			return $process->getOutput() . $process->getErrorOutput();
		} finally {
			$isolated->cleanup();
		}
	}

}
