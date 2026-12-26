<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Metadata;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\DeadCode\ContainerUsageExtractor;
use OriPhpstan\Nette\Dic\DeadCode\ContainerUsages;
use OriPhpstan\Nette\Dic\Metadata\ConfiguredMethodNames;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function array_keys;
use function count;
use function strncmp;

/**
 * Without a container loader, or with one that fails, the identifiers of the `.neon` files under the paths: a `.neon`
 * file named itself or found under a directory, never another file or a path that does not exist.
 */
final class ConfiguredMethodNamesTest extends BaseTestCase
{

	private const NeonIdentifiers = ['a', 'create', 'decorator', 'foo', 'inject', 'services', 'setup'];

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('orisai-configured-method-names');
		FileSystem::write($this->dir . '/named.neon', "services:\n\t- Foo::create()::setUp(%a%)\n");
		FileSystem::write($this->dir . '/named.php', '<?php notNeon();');
		FileSystem::write($this->dir . '/found/deeper/found.neon', 'decorator: [setup: [- inject()]]');
		FileSystem::write($this->dir . '/found/other.txt', 'notNeon');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testWithoutALoaderTheNeonIdentifiers(): void
	{
		$names = $this->names(new MultiContainerRegistry(null));

		self::assertSame(self::NeonIdentifiers, array_keys($names->methodNames()));
		self::assertSame(0, strncmp($names->digest(), 'neon:', 5));
	}

	public function testAFailingLoaderFallsBackToTheNeonIdentifiers(): void
	{
		$names = $this->names(new MultiContainerRegistry($this->dir . '/missing-loader.php'));

		self::assertSame(self::NeonIdentifiers, array_keys($names->methodNames()));
		self::assertSame(0, strncmp($names->digest(), 'neon:', 5));
	}

	public function testTheCompiledContainersAreParsedOnceForEveryProcess(): void
	{
		$registry = new MultiContainerRegistry(__DIR__ . '/../Fixtures/fixture-container-loader.php');
		$cache = new Cache(new MemoryCacheStorage());
		$parsed = [];
		$names = [];
		foreach (['first', 'second'] as $process) {
			$questions = new OpenQuestions();
			$names[$process] = $this->names($registry, $cache, $questions)->methodNames();
			$parsed[$process] = $questions->computations()['dic usages'] ?? 0;
		}

		self::assertArrayHasKey('configureparent', $names['first']);
		self::assertSame($names['first'], $names['second']);
		self::assertSame(['first' => count($registry->getContainerFilePaths()), 'second' => 0], $parsed);
	}

	private function names(
		MultiContainerRegistry $registry,
		?Cache $cache = null,
		?OpenQuestions $questions = null
	): ConfiguredMethodNames
	{
		return new ConfiguredMethodNames(
			$registry,
			new ContainerUsages(
				new ContainerUsageExtractor(),
				$cache ?? new Cache(new MemoryCacheStorage()),
				$questions ?? new OpenQuestions(),
			),
			[$this->dir . '/named.neon', $this->dir . '/named.php', $this->dir . '/missing'],
			[$this->dir . '/found'],
		);
	}

}
