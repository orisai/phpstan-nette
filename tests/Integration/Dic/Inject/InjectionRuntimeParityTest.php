<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject;

use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use Nette\Bridges\ApplicationDI\ApplicationExtension;
use Nette\Bridges\ApplicationDI\RoutingExtension;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\DI\Definitions\Statement;
use Nette\DI\Extensions\DecoratorExtension;
use Nette\DI\Extensions\InjectExtension;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\Inject\InjectionSites;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectDependency;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionPresenter;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTarget;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTargetChild;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTargetFactory;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTargetMaker;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\UnregisteredPresenter;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function assert;
use function is_string;

/**
 * When nette/di injects on the installed lines and what the compiled container shows of it, as InjectionSites reads it.
 */
final class InjectionRuntimeParityTest extends BaseTestCase
{

	private const DI = [
		'decorator' => [InjectionTargetChild::class => ['inject' => true]],
		'services' => [
			'dependency' => InjectDependency::class,
			'injected' => ['factory' => InjectionTarget::class, 'inject' => true],
			'plain' => ['factory' => InjectionTarget::class, 'autowired' => false],
			'decorated' => InjectionTargetChild::class,
			'factory' => ['implement' => InjectionTargetFactory::class, 'inject' => true],
			'plainFactory' => ['implement' => InjectionTargetFactory::class, 'autowired' => false],
			'maker' => InjectionTargetMaker::class,
			'made' => ['factory' => '@maker::make', 'inject' => true, 'autowired' => false],
			'madePlain' => ['factory' => '@maker::make', 'autowired' => false],
		],
	];

	public function testInjectionFollowsTheDefinitionsAndTheCompiledContainerShowsIt(): void
	{
		$container = self::compile('di', static function (Compiler $compiler): void {
			$compiler->addExtension('inject', new InjectExtension());
			$compiler->addExtension('decorator', new DecoratorExtension());
			$compiler->addConfig(self::DI);
			$compiler->addConfig(['services' => ['byHand' => [
				'factory' => InjectionTarget::class,
				'autowired' => false,
				'setup' => [new Statement([InjectExtension::class, 'callInjects'], ['@container', '@self'])],
			]]]);
		});

		self::assertTrue(self::target($container->getService('injected'))->isInjected());
		self::assertTrue(self::target($container->getService('plain'))->isUntouched());
		self::assertTrue(self::target($container->getService('decorated'))->isInjected());
		$factory = $container->getService('factory');
		assert($factory instanceof InjectionTargetFactory);
		self::assertTrue($factory->create()->isInjected());
		$plainFactory = $container->getService('plainFactory');
		assert($plainFactory instanceof InjectionTargetFactory);
		self::assertTrue($plainFactory->create()->isUntouched());
		self::assertTrue(self::target($container->getService('made'))->isInjected());
		self::assertTrue(self::target($container->getService('madePlain'))->isUntouched());
		self::assertTrue(self::target($container->getService('byHand'))->isInjected());

		$created = $container->createInstance(InjectionTarget::class);
		self::assertTrue(self::target($created)->isUntouched());
		$container->callInjects($created);
		self::assertTrue(self::target($created)->isInjected());
		$other = new InjectionTarget();
		InjectExtension::callInjects($container, $other);
		self::assertTrue($other->isInjected());

		$file = (new ReflectionClass($container))->getFileName();
		assert(is_string($file));
		[$services, $products] = InjectionSites::extract(FileSystem::read($file));
		$members = ['injecttarget' => true, '$annotated' => true];
		self::assertSame(
			['createServiceInjected', InjectionTarget::class, $members],
			$services['createserviceinjected'],
		);
		self::assertSame(['createServicePlain', InjectionTarget::class, []], $services['createserviceplain']);
		self::assertSame(
			['createServiceDecorated', InjectionTargetChild::class, $members],
			$services['createservicedecorated'],
		);
		self::assertSame(['createServiceMade', InjectionTarget::class, $members], $services['createservicemade']);
		self::assertSame(['createServiceMadePlain', InjectionTarget::class, []], $services['createservicemadeplain']);
		self::assertSame(
			['createServiceByHand', InjectionTarget::class, [InjectionSites::ALL => true]],
			$services['createservicebyhand'],
		);
		self::assertSame(
			['createServiceFactory', InjectionTargetFactory::class, []],
			$services['createservicefactory'],
		);
		self::assertArrayNotHasKey('createservicecontainer', $services);
		self::assertSame(
			[
				['createServiceFactory::create()', InjectionTarget::class, $members],
				['createServicePlainFactory::create()', InjectionTarget::class, []],
			],
			$products,
		);
	}

	public function testPresentersAreInjectedWhereverNetteApplicationCreatesThem(): void
	{
		$container = self::compile('application', static function (Compiler $compiler): void {
			$compiler->addExtension('http', new HttpExtension());
			$compiler->addExtension('routing', new RoutingExtension());
			$compiler->addExtension('application', new ApplicationExtension(false, [], null));
			$compiler->addExtension('inject', new InjectExtension());
			$compiler->addConfig([
				'application' => ['scanComposer' => false, 'scanDirs' => false],
				'services' => [
					'dependency' => InjectDependency::class,
					'presenter' => InjectionPresenter::class,
				],
			]);
		});

		$presenter = $container->getService('presenter');
		assert($presenter instanceof InjectionPresenter);
		self::assertTrue($presenter->isInjected());

		$factory = $container->getByType(IPresenterFactory::class);
		assert($factory instanceof PresenterFactory);
		$factory->setMapping(['*' => 'Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\*Module\*Presenter']);
		if (InstalledVersionsGuard::satisfies('nette/application', '>=3.3')) {
			$this->expectException(InvalidPresenterException::class);
		}

		$unregistered = $factory->createPresenter('Unregistered');
		self::assertInstanceOf(UnregisteredPresenter::class, $unregistered);
		self::assertTrue($unregistered->isInjected());
	}

	/**
	 * @param callable(Compiler): void $configure
	 */
	private static function compile(string $key, callable $configure): Container
	{
		$loader = new ContainerLoader(TempDirectory::path('orisai-injection'), true);
		$class = $loader->load(static function (Compiler $compiler) use ($configure): ?string {
			$configure($compiler);

			return null;
		}, $key);

		return self::container(new $class());
	}

	private static function container(object $container): Container
	{
		assert($container instanceof Container);

		return $container;
	}

	private static function target(object $object): InjectionTarget
	{
		assert($object instanceof InjectionTarget);

		return $object;
	}

}
