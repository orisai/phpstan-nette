<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Toolkit;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function dirname;
use const PHP_VERSION_ID;

/**
 * A report holding only PHPStan's not-file-specific `errors` (an ignore entry with a path and neither message nor
 * identifier) is no empty error set.
 */
final class InvalidationScenarioTest extends BaseTestCase
{

	public function testNotFileSpecificErrorsAreDecodedAsErrors(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 3),
			'harness-pin',
			static function (array $paths, string $tmpDir): string {
				FileSystem::createDir($tmpDir);
				$configPath = $tmpDir . '/pin.neon';
				FileSystem::write($configPath, Neon::encode(
					[
						'parameters' => [
							'customRulesetUsed' => true,
							'level' => 8,
							'phpVersion' => PHP_VERSION_ID,
							'tmpDir' => $tmpDir,
							// Plain `paths`, not the `paths!` override every other scenario uses: this
							// config includes nothing, and the override marker has no key to override.
							'paths' => [$paths[0]],
							'ignoreErrors' => [['path' => $paths[0]]],
						],
					],
					true,
				));

				return $configPath;
			},
		);

		try {
			// Deliberately declares nothing: the report has to be file-error-free for the
			// not-file-specific channel to be the ONLY thing under test.
			$scenario->write('scratch.php', "<?php declare(strict_types = 1);\n");

			$run = $scenario->run();

			self::assertNotSame(
				'(no errors)',
				$run->getErrorText(),
				'a report the analysis signalled as failing must never decode as the empty error set',
			);
			self::assertStringStartsWith('(not file-specific) :: Ignored error {"path":', $run->getErrorText());
			self::assertStringEndsWith('} is missing a message or an identifier.', $run->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

}
