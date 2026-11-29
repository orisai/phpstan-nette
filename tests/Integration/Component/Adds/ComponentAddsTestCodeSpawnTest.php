<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// The adds of test code count where component.adds.fromTests says so, by default in a library and not in a project
// (ruling of 2026-11-25), in a run of every file (the typed tier) and in a run of the reading file only (the syntactic
// index), and a warm run answers as the cold one.
final class ComponentAddsTestCodeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-test-code');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	foreach (['src', 'tests'] as $dir) {
		if (is_file(__DIR__ . '/../' . $dir . '/' . $class . '.php')) {
			require_once __DIR__ . '/../' . $dir . '/' . $class . '.php';
		}
	}
});

PHP);
		$this->project->write('src/TestedPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TestedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$this->project->write('tests/ProbeTest.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ProbeTest
{

	public function testOutside(TestedPresenter $presenter): void
	{
		$presenter->addComponent(new Nette\Application\UI\Control(), 'outside');
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTestCodeCountsAsConfigured(): void
	{
		$certain = "TestedPresenter.php:8 Component 'outside' does not exist on TestedPresenter. | No path holds it"
			. ' here, and TestedPresenter declares no createComponentOutside().';
		$possibly = "TestedPresenter.php:8 Component 'outside' may not exist on TestedPresenter. | The container may"
			. " hold children the analysis does not name: ProbeTest::testOutside() adds it. Check isset(\$container['outside'])"
			. ' before reading it.';

		foreach (
			[
				['project', null, $certain],
				['project', true, $possibly],
				['library', null, $possibly],
				['library', false, $certain],
			] as [$type, $fromTests, $expected]
		) {
			$label = $type . ' ' . ($fromTests === null ? 'automatic' : ($fromTests ? 'counted' : 'not counted'));
			self::assertSame([$expected], $this->findings($type, $fromTests, []), $label);
			self::assertSame([$expected], $this->findings($type, $fromTests, []), $label . ', warm');
			self::assertSame(
				[$expected],
				$this->findings($type, $fromTests, [$this->project->path('src/TestedPresenter.php')]),
				$label . ', the reading file alone',
			);
		}
	}

	/**
	 * @param list<string> $arguments
	 * @return list<string>
	 */
	private function findings(string $type, ?bool $fromTests, array $arguments): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'trace' => ['packageType' => $type, 'testPaths' => ['tests']],
					'nette' => ['component' => ['adds' => ['fromTests' => $fromTests]]],
				],
			],
			['src', 'tests'],
			[],
			$arguments,
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['message'] . ' | '
				. $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		return $findings;
	}

}
