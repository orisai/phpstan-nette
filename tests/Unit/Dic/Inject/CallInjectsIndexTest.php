<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\Inject\CallInjectsIndex;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

/**
 * The classes a callInjects() call may inject as the syntax tells; `*` where it tells none.
 */
final class CallInjectsIndexTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Calls = <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\DI\Container;

final class Calls
{

	private object $held;

	public function created(Container $container): void
	{
		$container->callInjects(new Created());
	}

	public function property(Container $container): void
	{
		$container->callInjects($this->held);
	}

	public function nullableParameter(Container $container, ?Typed $object): void
	{
		$container->callInjects($object);
	}

	public function untypedParameter(Container $container, $object): void
	{
		$container->callInjects($object);
	}

	public function made(Container $container): void
	{
		$object = $this->make();
		$container->callInjects($object);
	}

	private function make(): object
	{
		return new Created();
	}

}

PHP;

	public function testTheClassesTheSyntaxTells(): void
	{
		$dir = TempDirectory::path('orisai-call-injects');
		FileSystem::write($dir . '/Calls.php', self::Calls);
		FileSystem::write($dir . '/Broken.php', "<?php\n\$container->callInjects(\n");

		try {
			self::assertSame(
				[
					[$dir . '/Broken.php', 0, [CallInjectsIndex::ANY]],
					[$dir . '/Calls.php', 14, ['App\Created']],
					[$dir . '/Calls.php', 19, [CallInjectsIndex::ANY]],
					[$dir . '/Calls.php', 24, ['App\Typed']],
					[$dir . '/Calls.php', 29, [CallInjectsIndex::ANY]],
					[$dir . '/Calls.php', 35, [CallInjectsIndex::ANY]],
				],
				self::index($dir)->facts(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	private static function index(string $dir): CallInjectsIndex
	{
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new CallInjectsIndex([$dir], $fileFinder, $parser, new Cache(new MemoryCacheStorage()), null, 'test');
	}

}
