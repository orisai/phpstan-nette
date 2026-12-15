<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject;

use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\DI\Definitions\Statement;
use Nette\DI\Extensions\InjectExtension;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\Inject\CallInjectsIndex;
use OriPhpstan\Nette\Dic\Inject\ContainerInjections;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Cache\Cache;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectDependency;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTarget;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectionTargetFactory;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestFileFinder;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function getcwd;
use function serialize;
use function var_export;

/**
 * The answers ContainerInjections gives where it cannot tell which members the containers set: each assumes the
 * members injected and names why.
 */
final class ContainerInjectionsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const CallInjects = [InjectExtension::class, 'callInjects'];

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('orisai-container-injections');
		FileSystem::createDir($this->dir . '/src');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testWithoutALoaderEveryClassIsAssumedInjected(): void
	{
		self::assertSame(
			'assumed:no container loader',
			$this->injections(new MultiContainerRegistry(null))->answerFor(InjectionTarget::class)->value(),
		);
	}

	public function testAFailingLoaderIsAssumedInjected(): void
	{
		self::assertSame(
			'assumed:unavailable:LogicException',
			$this->injections(new MultiContainerRegistry($this->dir . '/missing.php'))
				->answerFor(InjectionTarget::class)
				->value(),
		);
	}

	public function testAnUnknownClassIsAssumedInjected(): void
	{
		self::assertSame(
			'assumed:unknown class',
			$this->injections($this->registry('plain', []))->answerFor('Tests\Nowhere\Unknown')->value(),
		);
	}

	public function testACallInjectsOnAnObjectOfAnUnknownClassMayInjectAnyClass(): void
	{
		$file = $this->dir . '/src/Injector.php';
		FileSystem::write($file, <<<'PHP'
<?php declare(strict_types = 1);

function inject(Nette\DI\Container $container): void
{
	$container->callInjects(new Tests\Nowhere\Unknown());
}

PHP);

		self::assertSame(
			'assumed:callInjects() in ' . $file,
			$this->injections($this->registry('plain', []))->answerFor(InjectionTarget::class)->value(),
		);
	}

	public function testAServiceTheContainerCallsInjectsOnIsAssumedInjected(): void
	{
		$registry = $this->registry('service', ['services' => [
			'dependency' => InjectDependency::class,
			'byHand' => [
				'factory' => InjectionTarget::class,
				'setup' => [new Statement(self::CallInjects, ['@container', '@self'])],
			],
		]]);

		self::assertSame(
			'assumed:service byHand (default)',
			$this->injections($registry)->answerFor(InjectionTarget::class)->value(),
		);
	}

	public function testAProductTheFactoryCallsInjectsOnIsAssumedInjected(): void
	{
		$registry = $this->registry('factory', ['services' => [
			'dependency' => InjectDependency::class,
			'byHand' => [
				'implement' => InjectionTargetFactory::class,
				'setup' => [new Statement(self::CallInjects, ['@container', '@self'])],
			],
		]]);

		self::assertSame(
			'assumed:factory byHand (default)',
			$this->injections($registry)->answerFor(InjectionTarget::class)->value(),
		);
	}

	/**
	 * @param array<mixed> $config
	 */
	public static function compile(string $key, array $config): Container // @phpstan-ignore shipmonk.deadMethod (the generated loaders call it)
	{
		$loader = new ContainerLoader(TempDirectory::path('orisai-container-injections-di'), true);
		$class = $loader->load(static function (Compiler $compiler) use ($config): void {
			$compiler->addExtension('inject', new InjectExtension());
			$compiler->addConfig($config);
		}, $key);

		return self::container(new $class());
	}

	private static function container(object $container): Container
	{
		assert($container instanceof Container);

		return $container;
	}

	/**
	 * @param array<mixed> $config
	 */
	private function registry(string $key, array $config): MultiContainerRegistry
	{
		$loader = $this->dir . '/loader-' . $key . '.php';
		FileSystem::write($loader, '<?php return ' . self::class . '::compile(' . var_export($key, true) . ', '
			. 'unserialize(' . var_export(serialize($config), true) . '));');

		return new MultiContainerRegistry($loader);
	}

	private function injections(MultiContainerRegistry $registry): ContainerInjections
	{
		$container = self::getContainer();
		$fileFinder = TestFileFinder::create((string) getcwd());
		$parser = $container->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$cache = $container->getByType(Cache::class);

		return new ContainerInjections(
			$registry,
			new CallInjectsIndex([$this->dir . '/src'], $fileFinder, $parser, $cache, null, 'test'),
			$container->getByType(ReflectionProvider::class),
			$cache,
			new OpenQuestions(),
			'test',
		);
	}

}
