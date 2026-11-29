<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use OriPhpstan\Nette\Dic\Inject\CallInjectsIndex;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\CountingParser;
use Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures\InjectedService;
use function assert;

final class CallInjectsIndexCodeVersionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/Fixtures/CallInjects';

	public function testTheCallsOfAFileAreReadAgainUnderAnotherCodeVersion(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$parser = self::countingParser();

		$facts = self::index($parser, $cache, 'a')->facts();
		self::assertSame([[self::FIXTURES . '/InjectsByHand.php', 14, [InjectedService::class]]], $facts);
		self::assertSame(1, $parser->count);
		self::assertSame($facts, self::index($parser, $cache, 'a')->facts());
		self::assertSame(1, $parser->count);
		self::assertSame($facts, self::index($parser, $cache, 'b')->facts());
		self::assertSame(2, $parser->count);
	}

	private static function index(Parser $parser, Cache $cache, string $codeVersion): CallInjectsIndex
	{
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);

		return new CallInjectsIndex([self::FIXTURES], $fileFinder, $parser, $cache, null, $codeVersion);
	}

	private static function countingParser(): CountingParser
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new CountingParser($parser);
	}

}
