<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link;

use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ListedPresenterNaming;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function implode;
use function strpos;

/**
 * A presenter factory without an inverse: a service of the project's PHPStan configuration names its presenters, for
 * links and for templates.
 */
final class PresenterNamingSpawnTest extends BaseTestCase
{

	public function testANamingServiceNamesThePresentersOfLinksAndTemplates(): void
	{
		self::assertSame(
			[
				"StartPage.php:14 Link destination 'Missing:show' names presenter 'Module:Missing', which the presenter factory refuses.",
			],
			$this->analyse(
				['naming' => ['class' => ListedPresenterNaming::class, 'tags' => ['orisai.nette.presenterNaming']]],
			),
		);
	}

	public function testWithoutOneTheyAreNotChecked(): void
	{
		$messages = implode("\n", $this->analyse([]));

		self::assertStringContainsString("'Target:default' is relative to the module of App\StartPage", $messages);
		self::assertStringContainsString("'Missing:show' is relative to the module of App\StartPage", $messages);
		self::assertStringContainsString('the presenter factory maps no known name to class App\StartPage', $messages);
		self::assertStringContainsString('default.latte:1 Undefined variable: $given', $messages);
	}

	/**
	 * @param array<string, mixed> $services
	 * @return list<string>
	 */
	private function analyse(array $services): array
	{
		$project = ScratchProject::create('presenter-naming');
		try {
			$project->write('src/StartPage.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class StartPage extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->given = 1;
		$this->link('Target:default');
		$this->link('Missing:show');
	}

}
PHP);
			$project->write('src/TargetPage.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class TargetPage extends Presenter
{

	public function actionDefault(): void
	{
		$this->terminate();
	}

}
PHP);
			$project->write('src/templates/Start/default.latte', "{\$given}\n");
			$project->write('loader.php', <<<'PHP'
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ListedPresenterFactory;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;

spl_autoload_register(static function (string $class): void {
	if (strncmp($class, 'App\\', 4) === 0) {
		throw new LogicException("$class is loaded.");
	}
});

return new LinkContainer(new ListedPresenterFactory([
	'Module:Start' => 'App\\StartPage',
	'Module:Target' => 'App\\TargetPage',
]));
PHP);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'ignoreErrors' => [['identifier' => 'orisai.nette.containerLoader.missingService', 'reportUnmatched' => false]],
					'fileExtensions' => ['php', 'latte'],
					'scanDirectories' => [$project->path('src')],
					'orisai' => ['nette' => [
						'dic' => ['containerLoader' => $project->path('loader.php')],
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true],
							'templateFactoryContainerLoader' => $project->path('loader.php'),
						],
					]],
				],
				['src'],
				$services,
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);

		$messages = [];
		foreach ($result['messages'] as $message) {
			if (
				strpos($message['identifier'] ?? '', 'orisai.nette.') === 0
				|| $message['identifier'] === 'variable.undefined'
			) {
				$messages[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
			}
		}

		return $messages;
	}

}
