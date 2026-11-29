<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function dirname;
use function file_exists;
use function filemtime;
use function implode;
use function sort;
use function str_replace;
use function touch;

// Inject members follow what the compiled containers do (docs/internals/dic.md#inject-members-the-container-does-not-set):
// a member no service of its class gets is reported, certain where every object the containers create misses it and
// possible where some do or where first-party code creates the object with `new`; PHPStan's own uninitialised-property
// check and the dead-code detector see such a member as not injected. A presenter, a class a first-party callInjects()
// reaches, an abstract class nothing creates and a class without a container loader stay injected. A neon edit flips
// the findings on a warm run as on a cold one.
final class InjectNotConfiguredSpawnTest extends BaseTestCase
{

	// The container calls Maker::make() for the makerMade service; the DI usage provider does not mark a service method
	// a factory calls yet (follow-ups.md, DI).
	private const DEAD = [
		'Abstracted.php:11 :: shipmonk.deadMethod :: Unused Abstracted::injectAbstracted',
		'Consumer.php:6 :: shipmonk.deadMethod :: Unused Consumer::consume',
		'Maker.php:6 :: shipmonk.deadMethod :: Unused Maker::make',
	];

	private const FOUND = [
		'MakerMade.php:11 :: orisai.nette.dic.injectNotConfigured :: Method MakerMade::injectMakerMade() is marked to be'
			. ' injected, but no service of MakerMade is configured to inject.',
		'MakerMade.php:11 :: shipmonk.deadMethod :: Unused MakerMade::injectMakerMade',
		'MakerMade.php:6 :: property.uninitialized :: Class MakerMade has an uninitialized property $fromMethod. Give'
			. ' it default value or assign it in the constructor.',
		'MakerMade.php:9 :: orisai.nette.dic.injectNotConfigured :: Property MakerMade::$dep is marked to be injected,'
			. ' but no service of MakerMade is configured to inject.',
		'MakerMade.php:9 :: shipmonk.deadProperty.neverWritten :: Property MakerMade::$dep is never written',
		'FactoryMade.php:11 :: orisai.nette.dic.injectNotConfigured :: Method FactoryMade::injectFactoryMade() is marked'
			. ' to be injected, but no service of FactoryMade is configured to inject.',
		'FactoryMade.php:11 :: shipmonk.deadMethod :: Unused FactoryMade::injectFactoryMade',
		'FactoryMade.php:6 :: property.uninitialized :: Class FactoryMade has an uninitialized property $fromMethod. Give'
			. ' it default value or assign it in the constructor.',
		'FactoryMade.php:9 :: orisai.nette.dic.injectNotConfigured :: Property FactoryMade::$dep is marked to be'
			. ' injected, but no service of FactoryMade is configured to inject.',
		'FactoryMade.php:9 :: shipmonk.deadProperty.neverWritten :: Property FactoryMade::$dep is never written',
		'Partial.php:11 :: orisai.nette.dic.possiblyInjectNotConfigured :: Method Partial::injectPartial() is marked to'
			. ' be injected, but some services of Partial may not be configured to inject.',
		'Partial.php:9 :: orisai.nette.dic.possiblyInjectNotConfigured :: Property Partial::$dep is marked to be'
			. ' injected, but some services of Partial may not be configured to inject.',
	];

	// phpstan/phpstan-nette, installed here, initialises an `@inject` property itself, or-ed with the library's answer.
	private const PLAIN = [
		'Plain.php:11 :: orisai.nette.dic.injectNotConfigured :: Method Plain::injectPlain() is marked to be injected,'
			. ' but no service of Plain is configured to inject.',
		'Plain.php:11 :: shipmonk.deadMethod :: Unused Plain::injectPlain',
		'Plain.php:6 :: property.uninitialized :: Class Plain has an uninitialized property $fromMethod. Give it default'
			. ' value or assign it in the constructor.',
		'Plain.php:9 :: orisai.nette.dic.injectNotConfigured :: Property Plain::$dep is marked to be injected, but no'
			. ' service of Plain is configured to inject.',
		'Plain.php:9 :: shipmonk.deadProperty.neverWritten :: Property Plain::$dep is never written',
	];

	private const UNSEEN = [
		'Unseen.php:11 :: orisai.nette.dic.possiblyInjectNotConfigured :: Method Unseen::injectUnseen() is marked to be'
			. ' injected, but Unseen is created where nothing may inject it.',
		'Unseen.php:11 :: shipmonk.deadMethod :: Unused Unseen::injectUnseen',
		'Unseen.php:9 :: orisai.nette.dic.possiblyInjectNotConfigured :: Property Unseen::$dep is marked to be'
			. ' injected, but Unseen is created where nothing may inject it.',
	];

	// Without a loader the dead-code detector keeps its own answer for inject methods: those of DicUsageProvider, none.
	private const NO_LOADER = [
		'Abstracted.php:11 :: shipmonk.deadMethod :: Unused Abstracted::injectAbstracted',
		'Consumer.php:6 :: shipmonk.deadMethod :: Unused Consumer::consume',
		'FactoryMade.php:11 :: shipmonk.deadMethod :: Unused FactoryMade::injectFactoryMade',
		'InjectBase.php:11 :: shipmonk.deadMethod :: Unused InjectBase::injectInjectBase',
		'Injected.php:11 :: shipmonk.deadMethod :: Unused Injected::injectInjected',
		'Maker.php:6 :: shipmonk.deadMethod :: Unused Maker::make',
		'MakerMade.php:11 :: shipmonk.deadMethod :: Unused MakerMade::injectMakerMade',
		'Partial.php:11 :: shipmonk.deadMethod :: Unused Partial::injectPartial',
		'Plain.php:11 :: shipmonk.deadMethod :: Unused Plain::injectPlain',
		'Reached.php:11 :: shipmonk.deadMethod :: Unused Reached::injectReached',
		'Unseen.php:11 :: shipmonk.deadMethod :: Unused Unseen::injectUnseen',
	];

	public function testMembersNoServiceInjectsAreReportedAndAConfigurationEditFlipsThemWarmAsCold(): void
	{
		$scenario = $this->newScenario('inject-not-configured', true);
		try {
			$this->seed($scenario);
			$seeded = $scenario->settle();
			self::assertSame(
				self::errorText([...self::DEAD, ...self::FOUND, ...self::PLAIN, ...self::UNSEEN]),
				$seeded->getErrorText(),
			);
			self::assertSame($seeded->getErrorText(), $scenario->cold()->getErrorText(), 'seeded: cold == warm');

			$this->writeConfig($scenario, true);
			$first = $scenario->run();
			self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
			self::assertSame(['Plain.php'], $first->getAnalysedFiles());
			$warm = $scenario->settle();
			self::assertSame(self::errorText([...self::DEAD, ...self::FOUND, ...self::UNSEEN]), $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText(), 'edited: cold == warm');
		} finally {
			$scenario->cleanup();
		}
	}

	// A container that does not list every service under each of its types in its wiring is read through reflection.
	public function testARestrictedTypeExportGivesTheSameAnswers(): void
	{
		$scenario = $this->newScenario('inject-restricted-export', true);
		try {
			$this->seed($scenario, false);
			self::assertSame(
				self::errorText([...self::DEAD, ...self::FOUND, ...self::PLAIN, ...self::UNSEEN]),
				$scenario->settle()->getErrorText(),
			);
		} finally {
			$scenario->cleanup();
		}
	}

	public function testWithoutAContainerLoaderEveryMemberIsInjected(): void
	{
		$scenario = $this->newScenario('inject-no-loader', false);
		try {
			$this->seed($scenario);
			self::assertSame(self::errorText(self::NO_LOADER), $scenario->settle()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	// An object created in test code is no sign that something creates it without injecting in a project, whose tests are
	// probes; in a library it is (ruling of 2026-11-26).
	public function testTestCodeCreatingAnObjectCountsInALibraryOnly(): void
	{
		$probed = [
			'Probed.php:11 :: orisai.nette.dic.possiblyInjectNotConfigured :: Method Probed::injectProbed() is marked to be'
				. ' injected, but Probed is created where nothing may inject it.',
			'Probed.php:11 :: shipmonk.deadMethod :: Unused Probed::injectProbed',
			'Probed.php:9 :: orisai.nette.dic.possiblyInjectNotConfigured :: Property Probed::$dep is marked to be'
				. ' injected, but Probed is created where nothing may inject it.',
		];
		$unused = ['Probed.php:11 :: shipmonk.deadMethod :: Unused Probed::injectProbed'];
		foreach (['project' => $unused, 'library' => $probed] as $type => $expected) {
			$scenario = $this->newScenario('inject-test-code-' . $type, true, $type);
			try {
				$this->seed($scenario);
				$scenario->write('Probed.php', self::target('Probed'));
				$scenario->write('tests/ProbeTest.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ProbeTest
{

	public function testProbed(): string
	{
		return (new Probed())->read();
	}

}

PHP);
				$errors = $scenario->settle()->getErrorText();
				self::assertSame(
					self::errorText([
						...self::DEAD,
						...self::FOUND,
						...self::PLAIN,
						...$expected,
						...self::UNSEEN,
						'tests/ProbeTest.php:6 :: shipmonk.deadMethod :: Unused ProbeTest::testProbed',
					]),
					$errors,
					$type,
				);
			} finally {
				$scenario->cleanup();
			}
		}
	}

	private function newScenario(string $name, bool $loader, ?string $packageType = null): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static function (array $paths, string $tmpDir) use ($loader, $packageType): string {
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

				if ($packageType !== null) {
					$parameters['orisai']['trace']['packageType'] = $packageType;
					$parameters['orisai']['trace']['testPaths'] = [$paths[0] . '/tests'];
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

	private function seed(InvalidationScenario $scenario, bool $exportTypes = true): void
	{
		$scenario->write('Dep.php', self::plainClass('Dep'));
		foreach (['Injected', 'Plain', 'Partial', 'Unseen', 'Reached'] as $class) {
			$scenario->write($class . '.php', self::target($class));
		}

		$scenario->write(
			'Abstracted.php',
			str_replace('class Abstracted', 'abstract class Abstracted', self::target('Abstracted')),
		);
		$scenario->write(
			'InjectBase.php',
			str_replace('class InjectBase', 'abstract class InjectBase', self::target('InjectBase')),
		);
		$scenario->write(
			'InjectChild.php',
			str_replace(
				'class InjectChild',
				'final class InjectChild extends InjectBase',
				self::plainClass('InjectChild'),
			),
		);
		$scenario->write('FactoryMade.php', self::target('FactoryMade'));
		$scenario->write('MakerMade.php', self::target('MakerMade'));
		$scenario->write('Maker.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Maker
{

	public function make(): MakerMade
	{
		return new MakerMade();
	}

}

PHP);
		$scenario->write('FactoryMadeFactory.php', <<<'PHP'
<?php declare(strict_types = 1);

interface FactoryMadeFactory
{

	public function create(): FactoryMade;

}

PHP);
		$scenario->write('TargetPresenter.php', str_replace(
			'class TargetPresenter',
			'class TargetPresenter extends Nette\Application\UI\Presenter',
			self::target('TargetPresenter'),
		));
		$scenario->write('Consumer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Consumer
{

	public function consume(
		Injected $injected,
		Plain $plain,
		Partial $partial,
		Unseen $unseen,
		Reached $reached,
		Abstracted $abstracted,
		InjectChild $child,
		FactoryMadeFactory $factory,
		MakerMade $makerMade,
		TargetPresenter $presenter,
		Nette\DI\Container $container
	): string
	{
		$created = new Unseen();
		$manual = new Reached();
		$container->callInjects($manual);

		return implode(',', [
			$injected->read(),
			$plain->read(),
			$partial->read(),
			$unseen->read(),
			$reached->read(),
			$abstracted->read(),
			$child->read(),
			$factory->create()->read(),
			$makerMade->read(),
			$presenter->read(),
			$created->read(),
			$manual->read(),
		]);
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
		$compiler->addExtension('inject', new Nette\DI\Extensions\InjectExtension());
		$compiler->loadConfig($dir . '/config.neon');
	},
	'inject-not-configured',
);
spl_autoload_unregister($autoloader);

return ['default' => new $className([])];

PHP;
		FileSystem::write(
			$scenario->getScratchDir() . '/dic/loader.php',
			str_replace('{{ROOT}}', $projectRoot, $loader),
		);
		$this->writeConfig($scenario, false, $exportTypes);
	}

	private function writeConfig(InvalidationScenario $scenario, bool $plainInjected, bool $exportTypes = true): void
	{
		$plain = $plainInjected ? "\n\t\tinject: true" : '';
		$export = $exportTypes ? '' : "di:\n\texport:\n\t\ttypes: [Dep]\n\n";
		$path = $scenario->getScratchDir() . '/dic/config.neon';
		$previous = file_exists($path) ? (int) filemtime($path) : (int) filemtime(__FILE__);
		FileSystem::write($path, $export . <<<NEON
services:
	- Dep
	- Consumer
	injected:
		factory: Injected
		inject: true
	plain:
		factory: Plain$plain
	partial:
		factory: Partial
		inject: true
	partialAgain:
		factory: Partial
		autowired: false
	reached:
		factory: Reached
		autowired: false
	child:
		factory: InjectChild
		inject: true
	factoryMade:
		implement: FactoryMadeFactory
	maker: Maker
	makerMade:
		factory: @maker::make()

NEON);
		touch($path, $previous + 1);
	}

	private static function target(string $class): string
	{
		$method = 'inject' . $class;

		return <<<PHP
<?php declare(strict_types = 1);

class $class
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

	private static function plainClass(string $class): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class $class
{

}

PHP;
	}

	/**
	 * @param list<string> $errors
	 */
	private static function errorText(array $errors): string
	{
		sort($errors);

		return implode("\n", $errors);
	}

}
