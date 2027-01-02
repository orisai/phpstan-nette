<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use OriPhpstan\Nette\Latte\Rule\PathVariableRule;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_column;
use function dirname;

/**
 * The template of a presenter gets the presenter's variables whether or not PHP can load the presenter's class.
 */
final class PresenterNotLoadedSpawnTest extends BaseTestCase
{

	private const PRESENTER = <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class HomePresenter extends Presenter
{

	public function renderDefault(): void
	{
	}

}
PHP;

	private const LOADER = <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Bridges\ApplicationDI\ApplicationExtension;
use Nette\Bridges\ApplicationDI\LatteExtension;
use Nette\Bridges\ApplicationDI\RoutingExtension;
use Nette\Bridges\HttpDI\HttpExtension;

$loader = new Nette\DI\ContainerLoader(__DIR__ . '/container-cache', true);
$class = $loader->load(
	static function (Nette\DI\Compiler $compiler): void {
		$compiler->addExtension('http', new HttpExtension(true));
		$compiler->addExtension('routing', new RoutingExtension());
		$compiler->addExtension('application', new ApplicationExtension(false, [], null));
		$compiler->addExtension('latte', new LatteExtension(__DIR__ . '/container-cache', false));
		$compiler->addConfig(['application' => [
			'mapping' => ['*' => 'App\*Presenter'],
			'scanDirs' => false,
			'scanComposer' => false,
		]]);
	},
	'presenter-not-loaded',
);

return new $class();
PHP;

	/**
	 * @dataProvider loaded
	 */
	public function testThePresenterIsKnownToItsTemplate(bool $loaded): void
	{
		$project = ScratchProject::create('presenter-not-loaded');
		try {
			$project->write('src/HomePresenter.php', self::PRESENTER);
			$project->write('src/templates/Home/default.latte', "{\$presenter->getName()}\n{\$absent}\n");
			$project->write('loader.php', self::LOADER);
			$project->write('boot.php', "<?php\nrequire_once __DIR__ . '/src/HomePresenter.php';\n");
			$tests = dirname(__DIR__, 3) . '/tests/autoload.php';
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'projectType' => 'closed',
					'fileExtensions' => ['php', 'latte'],
					'bootstrapFiles' => $loaded ? [$tests, $project->path('boot.php')] : [$tests],
					'orisai' => ['nette' => ['latte' => [
						'enabled' => true,
						'templateFactoryContainerLoader' => $project->path('loader.php'),
					]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertSame(['Undefined variable: $absent'], array_column($result['messages'], 'message'));
		self::assertSame([PathVariableRule::UNDEFINED], array_column($result['messages'], 'identifier'));
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function loaded(): array
	{
		return ['loaded' => [true], 'not loaded' => [false]];
	}

}
