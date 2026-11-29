<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Nette\Component\Tracing\Events\EventAppendIndex;
use OriPhpstan\Nette\Tracing\Support\TestCode;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

// The stores of the component area keep what the code of this library read from a file under the identity of that code
// (ComponentTracingCodeVersion): an entry another version of the code stored is never served.
final class StoreCodeVersionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/Events/Fixtures';

	public function testTheEventAppendsOfAFileAreReadAgainUnderAnotherCodeVersion(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$file = self::FIXTURES . '/AppendsPresenter.php';
		$parser = self::countingParser();

		$appends = self::appendIndex($parser, $cache, 'a')->factsOf($file);
		self::assertNotSame([], $appends);
		self::assertSame(1, $parser->count);
		self::assertEquals($appends, self::appendIndex($parser, $cache, 'a')->factsOf($file));
		self::assertSame(1, $parser->count);
		self::assertEquals($appends, self::appendIndex($parser, $cache, 'b')->factsOf($file));
		self::assertSame(2, $parser->count);
	}

	public function testTheAddFactsAreReadAgainUnderAnotherCodeVersion(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$parser = self::countingParser();

		$declarations = self::addIndex($parser, $cache, 'a')->declarations();
		self::assertNotSame([], $declarations);
		$parsed = $parser->count;
		self::assertGreaterThan(0, $parsed);
		self::assertEquals($declarations, self::addIndex($parser, $cache, 'a')->declarations());
		self::assertSame($parsed, $parser->count);
		self::assertEquals($declarations, self::addIndex($parser, $cache, 'b')->declarations());
		self::assertSame(2 * $parsed, $parser->count);
	}

	public function testTheTypedAddFactsOfAFileAreReadAgainUnderAnotherCodeVersion(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$file = self::FIXTURES . '/AppendsGrid.php';
		$parser = self::countingParser();

		$facts = self::extracted(self::collector($parser, $cache, 'a'), $file);
		self::assertSame(1, $parser->count);
		self::assertEquals($facts, self::extracted(self::collector($parser, $cache, 'a'), $file));
		self::assertSame(1, $parser->count);
		self::assertEquals($facts, self::extracted(self::collector($parser, $cache, 'b'), $file));
		self::assertSame(2, $parser->count);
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

	private static function countingParser(): CountingParser
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new CountingParser($parser);
	}

	private static function fileFinder(): FileFinder
	{
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);

		return $fileFinder;
	}

	private static function appendIndex(Parser $parser, Cache $cache, string $codeVersion): EventAppendIndex
	{
		return new EventAppendIndex([self::FIXTURES], self::fileFinder(), $parser, $cache, null, $codeVersion);
	}

	private static function addIndex(Parser $parser, Cache $cache, string $codeVersion): ComponentAddIndex
	{
		return new ComponentAddIndex([self::FIXTURES], self::fileFinder(), $parser, $cache, null, null, $codeVersion);
	}

	private static function collector(Parser $parser, Cache $cache, string $codeVersion): TypedAddsCollector
	{
		$adds = self::getContainer()->getService('orisai.nette.component.adds');
		assert($adds instanceof ComponentAdds);
		$testCode = self::getContainer()->getService('orisai.nette.component.testCode');
		assert($testCode instanceof TestCode);

		return new TypedAddsCollector(
			new TypedAddSites(),
			$adds,
			$testCode,
			$cache,
			$parser,
			true,
			null,
			null,
			$codeVersion,
		);
	}

	/**
	 * @return mixed
	 */
	private static function extracted(TypedAddsCollector $collector, string $file)
	{
		$method = new ReflectionMethod(TypedAddsCollector::class, 'extracted');
		$method->setAccessible(true);

		return $method->invoke($collector, $file, null);
	}

}
