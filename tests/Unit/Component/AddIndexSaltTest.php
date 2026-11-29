<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use OriPhpstan\Nette\Tracing\Support\RuntimeOnlySymbols;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\DependencyInjection\Container;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersion;
use PHPStan\Reflection\BetterReflection\SourceStubber\ExtensionVersionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

// The add facts are kept under the configuration's salt: a PHP extension loaded for one run whose symbols the
// analysed code does not mention keeps them, another salt reads every file again.
final class AddIndexSaltTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/Events/Fixtures';

	public function testAnIrrelevantExtensionKeepsTheAddFacts(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$parser = self::countingParser();

		$declarations = $this->index($parser, $cache, [])->declarations();
		self::assertNotSame([], $declarations);
		$parsed = $parser->count;
		self::assertGreaterThan(0, $parsed);
		self::assertEquals($declarations, $this->index($parser, $cache, ['excimer_set_timeout'])->declarations());
		self::assertSame($parsed, $parser->count);
		self::assertEquals($declarations, $this->index($parser, $cache, [], ['custom' => 1])->declarations());
		self::assertSame(2 * $parsed, $parser->count);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-existence.neon',
		];
	}

	/**
	 * @param list<string> $runtimeOnlySymbols
	 * @param array<string, mixed> $parameters
	 */
	private function index(
		Parser $parser,
		Cache $cache,
		array $runtimeOnlySymbols,
		array $parameters = []
	): ComponentAddIndex
	{
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);

		return new ComponentAddIndex(
			[self::FIXTURES],
			$fileFinder,
			$parser,
			$cache,
			null,
			null,
			'a',
			$this->salt($runtimeOnlySymbols, $parameters),
		);
	}

	/**
	 * @param list<string> $runtimeOnlySymbols
	 * @param array<string, mixed> $parameters
	 */
	private function salt(array $runtimeOnlySymbols, array $parameters): PhpstanConfigSalt
	{
		$parameters['parametersNotInvalidatingCache'] = [];
		$container = $this->createStub(Container::class);
		$container->method('getParameters')->willReturn($parameters);
		$container->method('getParameter')->willReturnCallback(
			static fn (string $name): array => $name === 'paths' ? [self::FIXTURES] : [],
		);
		$container->method('getServicesByTag')->willReturn([]);
		$container->method('getByType')->willReturnMap([
			[PhpVersion::class, self::getContainer()->getByType(PhpVersion::class)],
			[ExtensionVersionProvider::class, self::getContainer()->getByType(ExtensionVersionProvider::class)],
		]);

		return new PhpstanConfigSalt(
			$container,
			[],
			[],
			new TokenFactsStore(),
			new RuntimeOnlySymbols($runtimeOnlySymbols),
		);
	}

	private static function countingParser(): CountingParser
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new CountingParser($parser);
	}

}
