<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Configuration;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sprintf;
use function strpos;

/**
 * Containers exporting no types give the same services; a service no container gives is said once.
 */
final class ContainerContentsSpawnTest extends BaseTestCase
{

	private const COMPILED = <<<'PHP'
<?php declare(strict_types = 1);

$loader = new Nette\DI\ContainerLoader(__DIR__ . '/container-cache', true);
$class = $loader->load(static function (Nette\DI\Compiler $compiler): void {
	$compiler->addExtension('http', new Nette\Bridges\HttpDI\HttpExtension(true));
	$compiler->addExtension('routing', new Nette\Bridges\ApplicationDI\RoutingExtension());
	$compiler->addExtension('application', new Nette\Bridges\ApplicationDI\ApplicationExtension(false, [], null));
	$compiler->addExtension('latte', new Nette\Bridges\ApplicationDI\LatteExtension(__DIR__ . '/latte-cache', false));
	$compiler->addExtension('di', new Nette\DI\Extensions\DIExtension());
	$compiler->addConfig([
		'application' => ['mapping' => ['*' => 'App\*Presenter'], 'scanDirs' => false, 'scanComposer' => false],
		'services' => ['latte.latteFactory' => ['setup' => [new Nette\DI\Definitions\Statement('addFilter', ['shout', 'strtoupper'])]]],
		'di' => ['export' => ['types' => %s]],
	]);
}, 'contents');

return ['web' => new $class()];
PHP;

	public function testAContainerExportingNoTypesGivesTheSameFindings(): void
	{
		$exporting = $this->analyse(sprintf(self::COMPILED, 'true'));
		self::assertSame(
			[
				"HomePresenter.php:14 Link destination 'Missing:default' names presenter 'Missing', but class App\\MissingPresenter does not exist.",
				"default.latte:2 Unknown Latte filter 'whisper'.",
			],
			$exporting,
		);
		self::assertSame($exporting, $this->analyse(sprintf(self::COMPILED, 'false')));
	}

	public function testServicesNoContainerGivesAreSaidOnce(): void
	{
		$gives = 'loader.php:1 The container loader gives no ';
		self::assertSame(
			[
				$gives . 'Nette\Application\IPresenterFactory: links to presenters are not checked;'
					. ' templates are not linked to presenters.',
				$gives . 'Nette\Application\UI\TemplateFactory: the template class and the variables the template factory sets'
					. ' are not known.',
				$gives . 'Nette\Bridges\ApplicationLatte\ILatteFactory: the filters, functions and tags of your Latte engine'
					. ' are not known.',
				"default.latte:1 Unknown Latte filter 'shout'.",
				"default.latte:2 Unknown Latte filter 'whisper'.",
			],
			$this->analyse("<?php declare(strict_types = 1);\n\nreturn new Nette\\DI\\Container();\n"),
		);
	}

	public function testAContainerOfAProjectWithoutPresentersNeedsNone(): void
	{
		$project = ScratchProject::create('container-contents-di');
		try {
			$project->write('src/Service.php', "<?php declare(strict_types = 1);\n\nfinal class Service\n{\n\n}\n");
			$project->write('empty.php', "<?php declare(strict_types = 1);\n\nreturn new Nette\\DI\\Container();\n");
			$project->write('several.php', <<<'PHP'
<?php declare(strict_types = 1);

return new class extends Nette\DI\Container {

	public function createServiceFirst(): Nette\Application\PresenterFactory
	{
		return new Nette\Application\PresenterFactory();
	}

	public function createServiceSecond(): Nette\Application\PresenterFactory
	{
		return new Nette\Application\PresenterFactory();
	}

};
PHP);
			$findings = [];
			foreach (['empty.php', 'several.php'] as $loader) {
				$result = $project->analyse(
					ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
						'orisai' => ['nette' => ['dic' => ['containerLoader' => $project->path($loader)]]],
					],
					['src'],
				);
				self::assertSame([], $result['errors'], $result['stderr']);
				$findings[$loader] = ConfigurationCorpus::messages($result['messages'], 'orisai.nette.');
			}
		} finally {
			$project->cleanup();
		}

		self::assertSame(
			[
				'empty.php' => [],
				'several.php' => [
					'The container loader gives no Nette\Application\IPresenterFactory: links to presenters are not checked.',
				],
			],
			$findings,
		);
	}

	public function testALoaderThatThrowsIsSaidOnce(): void
	{
		self::assertSame(
			[
				'loader.php:1 The container loader threw: Not built.',
				"default.latte:1 Unknown Latte filter 'shout'.",
				"default.latte:2 Unknown Latte filter 'whisper'.",
			],
			$this->analyse("<?php declare(strict_types = 1);\n\nthrow new LogicException('Not built.');\n", false),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(string $loader, bool $dic = true): array
	{
		$project = ScratchProject::create('container-contents');
		try {
			$project->write('src/HomePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class HomePresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->getTemplate()->setParameters(['name' => 'world']);
		$this->link('Home:default');
		$this->link('Missing:default');
	}

}
PHP);
			$project->write('src/templates/Home/default.latte', "{\$name|shout}\n{\$name|whisper}\n");
			$project->write('loader.php', $loader);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'orisai' => ['nette' => [
						'dic' => ['containerLoader' => $dic ? $project->path('loader.php') : null],
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true],
							'templateFactoryContainerLoader' => $project->path('loader.php'),
						],
					]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);

		$messages = [];
		foreach ($result['messages'] as $message) {
			if (strpos($message['identifier'] ?? '', 'orisai.nette.') === 0) {
				$messages[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
			}
		}

		return $messages;
	}

}
