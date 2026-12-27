<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function preg_match;
use function str_repeat;
use function str_replace;

/**
 * A helper filling the form it is given is typed while that form is traced: every read of the trace takes the types of
 * one pass over its body, however many reads there are.
 */
final class RepeatedScopePassSpawnTest extends BaseTestCase
{

	private const FIXTURE = 'HelpersReadingTheFormTheyFill.php';

	private const READ = "\t\t\$form->addSelect(\$name . '2', \$caption, \$this->optionsOf(\$form['filters']->getContainers()));\n";

	public function testMoreReadsInAHelperTakeNoMorePasses(): void
	{
		$code = FileSystem::read(__DIR__ . '/Fixtures/' . self::FIXTURE);
		$more = str_replace(self::READ, str_repeat(self::READ, 6), $code, $replaced);
		self::assertSame(1, $replaced);

		$passes = self::passes($code);
		self::assertGreaterThan(0, $passes);
		self::assertSame($passes, self::passes($more));
	}

	private static function passes(string $code): int
	{
		$root = dirname(__DIR__, 4);
		$scenario = InvalidationScenario::create(
			$root,
			'forms-scope-passes',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/computation-count.neon',
				$paths,
				$tmpDir,
				['bootstrapFiles' => [$root . '/tests/autoload.php']],
			)->getConfigPath(),
		);

		try {
			$text = $scenario->write(self::FIXTURE, $code)->singleProcess()->pristine()->getErrorText();
		} finally {
			$scenario->cleanup();
		}

		self::assertStringContainsString('Dumped type: Nette\Forms\Controls\TextInput', $text);
		$counted = preg_match('~' . ComputationCountRule::PREFIX . '\|scope pass\|(\d+)~', $text, $match) === 1;
		self::assertTrue($counted, $text);

		return (int) $match[1];
	}

}
