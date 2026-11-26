<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\DeadCode;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sort;
use function str_replace;
use function strpos;
use const PHP_VERSION_ID;

// What FrameworkUsageProvider tells shipmonk/dead-code-detector: an event call reads the event's property, a persistent
// parameter is read and written, a #[Parameter] property written, a #[TemplateVariable] property read and an inject
// property written by the framework; a property with none of these keeps both findings.
final class FrameworkUsageProviderSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('framework-usage-provider');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testFrameworkAccessesAreUsages(): void
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/EventSource.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EventSource
{

	use Nette\SmartObject;

	/** @var list<callable(string): void> */
	public array $onFired = [];

	/** @var list<callable(): void> */
	public array $onNeverFired = [];

	public function fire(): void
	{
		$this->onFired('x');
	}

}

PHP);
		$this->project->write('src/EventUser.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EventUser
{

	public function wire(EventSource $source): void
	{
		$source->onFired[] = static function (string $value): void {
		};
		$source->onNeverFired[] = static function (): void {
		};
		$source->fire();
	}

}

PHP);
		$this->project->write('src/StatePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class StatePresenter extends Nette\Application\UI\Presenter
{

	/** @persistent */
	public string $page;

	#[Nette\Application\Attributes\Persistent]
	public string $sort;

	#[Nette\Application\Attributes\Parameter]
	public string $id;

	#[Nette\Application\Attributes\TemplateVariable]
	public string $shown = '';

	/** @inject */
	public EventSource $source;

	#[Nette\DI\Attributes\Inject]
	public EventSource $other;

	public string $plain;

	public function actionDefault(): void
	{
		$this->shown = $this->source->onFired === [] && $this->other->onFired === [] ? $this->id : '';
	}

}

PHP);

		$expected = [
			'EventSource.php:12 shipmonk.deadProperty.neverRead Property EventSource::$onNeverFired is never read',
			'StatePresenter.php:24 shipmonk.deadProperty.neverRead Property StatePresenter::$plain is never read',
			'StatePresenter.php:24 shipmonk.deadProperty.neverWritten Property StatePresenter::$plain is never written',
		];
		// PHP 7.4 has no attributes: the lines are comments there, as for the framework.
		if (PHP_VERSION_ID < 80_000) {
			$expected = [
				$expected[0],
				'StatePresenter.php:10 shipmonk.deadProperty.neverRead Property StatePresenter::$sort is never read',
				'StatePresenter.php:10 shipmonk.deadProperty.neverWritten Property StatePresenter::$sort is never written',
				'StatePresenter.php:13 shipmonk.deadProperty.neverWritten Property StatePresenter::$id is never written',
				'StatePresenter.php:16 shipmonk.deadProperty.neverRead Property StatePresenter::$shown is never read',
				'StatePresenter.php:22 shipmonk.deadProperty.neverWritten Property StatePresenter::$other is never written',
				$expected[1],
				$expected[2],
			];
		}

		self::assertSame($expected, $this->findings());
	}

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$root = dirname(__DIR__, 3);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [$root . '/tests/autoload.php', $this->project->path('src/autoload.php')],
				'excludePaths' => [$this->project->path('src/autoload.php')],
			],
			['src'],
			[],
			[],
			[$this->project->extensionConfig(), $root . '/config/dead-code.neon'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'shipmonk.deadProperty.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
			}
		}

		sort($findings);

		return $findings;
	}

}
