<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function implode;
use function strpos;

// An answer relying on "this include does not touch $form" depends on the files the resolver names: an edit of the
// included file that changes the answer reaches a run with every store kept as it reaches a run with every store
// deleted, whether the target is a file PHPStan analyses (its dependency reaches the result cache) or one it does not
// (the resolver's fingerprint covers it).
final class IncludeAnswerInvalidationSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../../Component/Fixtures/invalidation.neon';

	private const CERTAIN = "main.php:9 :: orisai.nette.component.noSuchComponent :: Form component 'nope' does not exist.";

	private const POSSIBLE = "main.php:9 :: orisai.nette.component.possiblyNoSuchComponent :: Form component 'nope' may not exist.";

	private const QUIET = "<?php declare(strict_types = 1);\n\necho 'quiet';\n";

	private const WRITING = "<?php declare(strict_types = 1);\n\n\$form->addText('extra');\n";

	public function testAnEditOfAnAnalysedTargetReachesEveryRun(): void
	{
		$this->assertEditReachesEveryRun('part.php', false);
	}

	public function testAnEditOfATargetOutsideTheAnalysisReachesEveryRun(): void
	{
		$this->assertEditReachesEveryRun('../parts/part.php', true);
	}

	private function assertEditReachesEveryRun(string $target, bool $outside): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'include-answer',
			static function (array $paths, string $tmpDir) use ($outside): string {
				$wrapper = $tmpDir . '/include-answer-wrapper.neon';
				FileSystem::write($wrapper, Neon::encode([
					'includes' => [IsolatedPhpstanConfig::create(self::CONFIG, $paths, $tmpDir)->getConfigPath()],
					'parameters' => ['reportUnmatchedIgnoredErrors' => false],
					'services' => [[
						'class' => FixtureIncludeResolver::class,
						'arguments' => ['directory' => $outside ? dirname($tmpDir) . '/parts' : null],
						'tags' => ['orisai.nette.tracing.includeResolver'],
					]],
				], true));

				return $wrapper;
			},
		);
		$part = $outside ? $scenario->getScratchDir() . '/parts/part.php' : $scenario->getSourceDir() . '/part.php';

		try {
			FileSystem::write($part, self::QUIET);
			$scenario->write('main.php', self::main($target));
			$this->assertEveryRun($scenario, self::CERTAIN);

			FileSystem::write($part, self::WRITING);
			$this->assertEveryRun($scenario, self::POSSIBLE);

			FileSystem::write($part, self::QUIET);
			$this->assertEveryRun($scenario, self::CERTAIN);
		} finally {
			$scenario->cleanup();
		}
	}

	private function assertEveryRun(InvalidationScenario $scenario, string $expected): void
	{
		$warm = $scenario->settle()->getErrorText();
		self::assertSame($expected, self::withoutTarget($warm));
		self::assertSame($warm, $scenario->cold()->getErrorText());
		self::assertSame($warm, $scenario->pristine()->getErrorText());
	}

	private static function withoutTarget(string $errors): string
	{
		$lines = [];
		foreach (explode("\n", $errors) as $line) {
			if (strpos($line, 'part.php') === false) {
				$lines[] = $line;
			}
		}

		return implode("\n", $lines);
	}

	private static function main(string $target): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\\Forms\\Form;

\$form = new Form();
\$form->addText('email');
include __DIR__ . '/$target'; // include-targets: $target
echo \$form['email']->getValue();
echo \$form['nope']->getName();

PHP;
	}

}
