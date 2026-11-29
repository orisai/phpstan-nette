<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function dirname;
use function implode;
use function str_replace;

// A presenter is judged by what the compiled container does with it (design ruling of 2026-11-26): its service gets the
// inject tag nette/application adds, unless an extension overrides it; a presenter no container creates is injected by
// the presenter factory of nette/application 3.1 and 3.2 and cannot be created on 3.3, so it is not judged on any line.
// Without a container loader every presenter counts as injected.
final class InjectPresenterSpawnTest extends BaseTestCase
{

	private const OPTED_OUT = [
		'Consumer.php:6 :: shipmonk.deadMethod :: Unused Consumer::consume',
		'OptedOutPresenter.php:11 :: orisai.nette.dic.injectNotConfigured :: Method'
			. ' OptedOutPresenter::injectOptedOutPresenter() is marked to be injected, but no service of OptedOutPresenter'
			. ' is configured to inject.',
		'OptedOutPresenter.php:6 :: property.uninitialized :: Class OptedOutPresenter has an uninitialized property'
			. ' $fromMethod. Give it default value or assign it in the constructor.',
		'OptedOutPresenter.php:9 :: orisai.nette.dic.injectNotConfigured :: Property OptedOutPresenter::$dep is marked'
			. ' to be injected, but no service of OptedOutPresenter is configured to inject.',
		'OptedOutPresenter.php:9 :: shipmonk.deadProperty.neverWritten :: Property OptedOutPresenter::$dep is never'
			. ' written',
	];

	// shipmonk's own Nette usage provider takes a presenter's inject methods as used whatever the container does.
	private const NO_LOADER = [
		'Consumer.php:6 :: shipmonk.deadMethod :: Unused Consumer::consume',
	];

	public function testAPresenterIsJudgedByWhatTheContainerDoes(): void
	{
		$scenario = $this->newScenario('inject-presenters', true);
		try {
			$this->seed($scenario);
			$seeded = $scenario->settle();
			self::assertSame(implode("\n", self::OPTED_OUT), $seeded->getErrorText());
			self::assertSame($seeded->getErrorText(), $scenario->cold()->getErrorText(), 'cold == warm');
		} finally {
			$scenario->cleanup();
		}
	}

	public function testWithoutAContainerLoaderEveryPresenterIsInjected(): void
	{
		$scenario = $this->newScenario('inject-presenters-no-loader', false);
		try {
			$this->seed($scenario);
			self::assertSame(implode("\n", self::NO_LOADER), $scenario->settle()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private function newScenario(string $name, bool $loader): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static function (array $paths, string $tmpDir) use ($loader): string {
				$scratchDir = dirname($tmpDir);
				FileSystem::createDir($tmpDir);
				$sourceDir = $paths[0];
				FileSystem::write($scratchDir . '/dic/autoload.php', <<<PHP
<?php declare(strict_types = 1);

spl_autoload_register(static function (string \$class): void {
	\$file = '$sourceDir/' . \$class . '.php';
	if (is_file(\$file)) {
		require \$file;
	}
});

PHP);
				$parameters = [
					'tmpDir' => $tmpDir,
					'paths!' => $paths,
					'level' => 8,
					'customRulesetUsed' => true,
					'checkUninitializedProperties' => true,
					'netteServiceLocatorDynamicReturnType' => false,
					'bootstrapFiles' => [$scratchDir . '/dic/autoload.php'],
				];
				if ($loader) {
					$parameters['orisai']['nette'] = ['dic' => ['containerLoader' => $scratchDir . '/dic/loader.php']];
				}

				$configPath = $tmpDir . '/wrapper.neon';
				FileSystem::write($configPath, Neon::encode(
					[
						'includes' => [
							dirname(__DIR__, 4) . '/tests/extension.neon',
							dirname(__DIR__, 4) . '/config/dic-dead-code.neon',
							dirname(__DIR__, 4) . '/config/dead-code.neon',
						],
						'parameters' => $parameters,
					],
					true,
				));

				return $configPath;
			},
		);
	}

	private function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('Dep.php', <<<'PHP'
<?php declare(strict_types = 1);

class Dep
{

}

PHP);
		foreach (['RegisteredPresenter', 'OptedOutPresenter', 'UnregisteredPresenter'] as $class) {
			$scenario->write($class . '.php', self::presenter($class));
		}

		$scenario->write('Consumer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Consumer
{

	public function consume(
		RegisteredPresenter $registered,
		OptedOutPresenter $optedOut,
		UnregisteredPresenter $unregistered
	): string
	{
		return $registered->read() . $optedOut->read() . $unregistered->read();
	}

}

PHP);
		$projectRoot = dirname($scenario->getScratchDir(), 3);
		$loader = <<<'PHP'
<?php declare(strict_types = 1);

require_once '{{ROOT}}/tests/autoload.php';

$dir = __DIR__;
$src = dirname(__DIR__) . '/src';
$autoloader = static function (string $class) use ($src): void {
	$file = $src . '/' . $class . '.php';
	if (is_file($file)) {
		require $file;
	}
};
spl_autoload_register($autoloader);
$loader = new Nette\DI\ContainerLoader($dir . '/cache', true);
$className = $loader->load(
	static function (Nette\DI\Compiler $compiler) use ($dir): void {
		$compiler->addExtension('extensions', new Nette\DI\Extensions\ExtensionsExtension());
		$compiler->addExtension('di', new Nette\DI\Extensions\DIExtension());
		$compiler->addExtension('http', new Nette\Bridges\HttpDI\HttpExtension());
		$compiler->addExtension('routing', new Nette\Bridges\ApplicationDI\RoutingExtension());
		$compiler->addExtension('application', new Nette\Bridges\ApplicationDI\ApplicationExtension(false, []));
		$compiler->addExtension('optOut', new class extends Nette\DI\CompilerExtension {

			public function beforeCompile(): void
			{
				$this->getContainerBuilder()->getDefinition('optedOut')->addTag(
					Nette\DI\Extensions\InjectExtension::TAG_INJECT,
					false,
				);
			}

		});
		$compiler->addExtension('inject', new Nette\DI\Extensions\InjectExtension());
		$compiler->loadConfig($dir . '/config.neon');
	},
	'inject-presenters',
);
spl_autoload_unregister($autoloader);

return ['default' => new $className([])];

PHP;
		FileSystem::write(
			$scenario->getScratchDir() . '/dic/loader.php',
			str_replace('{{ROOT}}', $projectRoot, $loader),
		);
		FileSystem::write($scenario->getScratchDir() . '/dic/config.neon', <<<'NEON'
services:
	- Dep
	- Consumer
	registered: RegisteredPresenter
	optedOut: OptedOutPresenter

NEON);
	}

	private static function presenter(string $class): string
	{
		$method = 'inject' . $class;

		return <<<PHP
<?php declare(strict_types = 1);

class $class extends Nette\Application\UI\Presenter
{

	public Dep \$fromMethod;

	/** @inject */
	public Dep \$dep;

	public function $method(Dep \$dep): void
	{
		\$this->fromMethod = \$dep;
	}

	public function read(): string
	{
		return get_class(\$this->dep) . get_class(\$this->fromMethod);
	}

}

PHP;
	}

}
