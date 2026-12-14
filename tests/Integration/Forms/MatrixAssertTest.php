<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms;

use Nette\Utils\Json;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ChoiceAcceptedSet;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function glob;
use function implode;
use const PHP_BINARY;

/**
 * Drives the migrated Matrix fixtures through a real PHPStan analysis: each assertComponent()
 * / assertFormValues() call renders the resolved shape via the production ContainerModel and a
 * mismatch is reported as an error. A green run means every fixture shape matches its asserted
 * literal, exercised through the real extension wiring rather than the analyzer in isolation.
 */
final class MatrixAssertTest extends BaseTestCase
{

	public function testEveryMatrixAssertionMatches(): void
	{
		$this->assertMatches('MatrixAssert', InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2') ? 5 : 0);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testEveryMatrixAssertionOfEnumsMatches(): void
	{
		$this->assertMatches('MatrixAssertPhp81', 0);
	}

	private function assertMatches(string $directory, int $widenedExpected): void
	{
		$root = dirname(__DIR__, 3);

		$files = glob(dirname(__DIR__, 2) . '/Doubles/Forms/' . $directory . '/*.php');
		self::assertNotFalse($files);
		self::assertNotSame([], $files);

		$isolated = IsolatedPhpstanConfig::create(dirname(__DIR__, 2) . '/Unit/Forms/Component/component-php84.neon');

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					...$files,
					'-c',
					$isolated->getConfigPath(),
					'--error-format=json',
					'--no-progress',
					'--memory-limit=2048M',
				],
				$root,
			);
			$process->setTimeout(600.0);
			$process->run();

			/**
			 * @var array{files?: array<string, array{messages?: list<array{identifier?: string, line: int, message: string}>}>, errors?: list<string>} $decoded
			 */
			$decoded = Json::decode($process->getOutput(), Json::FORCE_ARRAY);
			$mismatches = [];
			$widened = 0;
			foreach ($decoded['files'] ?? [] as $file => $info) {
				foreach ($info['messages'] ?? [] as $message) {
					$identifier = $message['identifier'] ?? '';
					if (
						$identifier === 'orisai.nette.forms.componentShapeAssert'
						&& ChoiceAcceptedSet::isWidenedOnly($message['message'])
					) {
						$widened++;
					} elseif (
						$identifier === 'orisai.nette.forms.componentShapeAssert'
						|| $identifier === 'orisai.nette.forms.formValuesAssert'
					) {
						$mismatches[] = $file . ':' . $message['line'] . "\n" . $message['message'];
					}
				}
			}

			self::assertSame([], $decoded['errors'] ?? [], $process->getOutput() . $process->getErrorOutput());
			self::assertSame([], $mismatches, implode("\n\n", $mismatches));
			self::assertSame($widenedExpected, $widened);
		} finally {
			$isolated->cleanup();
		}
	}

}
