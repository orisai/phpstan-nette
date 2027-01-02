<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use LogicException;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use OriPhpstan\Nette\Support\ContainerLoader;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use PHPStan\Reflection\ReflectionProvider;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function assert;
use function basename;
use function is_array;
use function strlen;

/**
 * A loader file is run once whoever reads its containers, and no reader sees what another did to them.
 */
final class ContainerLoaderTest extends BaseTestCase
{

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('orisai-container-loader');
		FileSystem::write($this->dir . '/runs', '');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testEveryReaderOfTheContainersRunsTheFileOnce(): void
	{
		$file = $this->loader('return ["web" => new Nette\DI\Container(["a" => 1])];');
		$loader = new ContainerLoader();

		(new TemplateFactoryDefaultResolver($file, $loader))->resolve();
		$names = new PresenterNamesFactory($this->createMock(ReflectionProvider::class));
		(new DiscoveryResolver($file, [], $this->dir, $loader, null, null, $names))->presenterNameOf(
			'App\HomePresenter',
		);
		(new EngineSource($file, null, $loader))->resolve();
		(new PresenterMappings($file, $names, $loader))->get();
		$loader->load($this->dir . '/../' . FileSystem::read($this->dir . '/name') . '/loader.php');

		self::assertSame(1, $this->runs());
	}

	public function testAReaderSeesNoServiceAnotherAdded(): void
	{
		$file = $this->loader('return ["web" => new Nette\DI\Container(["a" => 1])];');
		$loader = new ContainerLoader();
		$first = self::web($loader->load($file));
		$first->addService('added', new stdClass());
		$second = self::web($loader->load($file));

		self::assertTrue($first->hasService('added'));
		self::assertFalse($second->hasService('added'));
		self::assertSame(['a' => 1], $second->getParameters());
	}

	public function testAContainerReturnedAloneIsCopiedToo(): void
	{
		$file = $this->loader('return new Nette\DI\Container();');
		$loader = new ContainerLoader();

		self::assertInstanceOf(Container::class, $loader->load($file));
		self::assertNotSame($loader->load($file), $loader->load($file));
		self::assertSame(1, $this->runs());
	}

	public function testWhatTheFileThrowsIsThrownToEveryReader(): void
	{
		$file = $this->loader('throw new LogicException("no container");');
		$loader = new ContainerLoader();
		$names = new PresenterNamesFactory($this->createMock(ReflectionProvider::class));
		self::assertNull((new PresenterMappings($file, $names, $loader))->get());

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('no container');

		try {
			(new MultiContainerRegistry($file, $loader))->getProfiles();
		} finally {
			self::assertSame(1, $this->runs());
		}
	}

	private function loader(string $code): string
	{
		$file = $this->dir . '/loader.php';
		FileSystem::write($this->dir . '/name', basename($this->dir));
		FileSystem::write(
			$file,
			"<?php\nfile_put_contents(__DIR__ . '/runs', '.', FILE_APPEND);\n" . $code . "\n",
		);

		return $file;
	}

	private function runs(): int
	{
		return strlen(FileSystem::read($this->dir . '/runs'));
	}

	/**
	 * @param mixed $containers
	 */
	private static function web($containers): Container
	{
		assert(is_array($containers) && $containers['web'] instanceof Container);

		return $containers['web'];
	}

}
