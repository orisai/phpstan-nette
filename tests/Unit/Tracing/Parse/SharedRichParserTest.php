<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Parse;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Tracing\Parse\RetainingParser;
use OriPhpstan\Nette\Tracing\Parse\SharedRichParser;
use PHPStan\File\FileHelper;
use PHPStan\Parser\CachedParser;
use PHPStan\Parser\Parser;
use PHPStan\Parser\PathRoutingParser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\CountingParser;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function realpath;
use function str_repeat;
use function sys_get_temp_dir;
use function uniqid;

final class SharedRichParserTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const First = __DIR__ . '/../Fixtures/Parse/First.php';

	private const Second = __DIR__ . '/../Fixtures/Parse/Second.php';

	private const Third = __DIR__ . '/../Fixtures/Parse/Third.php';

	private const Twin = __DIR__ . '/../Fixtures/Parse/Twin.txt';

	public function testAFileIsParsedOnceAndServedAsTheSameNodes(): void
	{
		$counting = $this->counting();
		$parser = new SharedRichParser($counting, 8);

		$first = $parser->parseFile(self::First);
		self::assertNotSame([], $first);
		self::assertSame($first, $parser->parseFile(self::First));
		self::assertSame($first, $parser->parseFile(__DIR__ . '/../Fixtures/Parse/../Parse/First.php'));
		self::assertSame([self::real(self::First) => 1], $counting->counts());
	}

	public function testTheLeastRecentlyUsedFileIsParsedAgainPastTheLimit(): void
	{
		$counting = $this->counting();
		$parser = new SharedRichParser($counting, 2);

		$parser->parseFile(self::First);
		$parser->parseFile(self::Second);
		$parser->parseFile(self::First);
		$parser->parseFile(self::Third);
		$parser->parseFile(self::First);
		$parser->parseFile(self::Second);

		self::assertSame([
			self::real(self::First) => 1,
			self::real(self::Second) => 2,
			self::real(self::Third) => 1,
		], $counting->counts());
	}

	public function testTheLeastRecentlyUsedFilesAreParsedAgainPastTheSourceBytesLimitNeverBelowThirtyTwo(): void
	{
		$dir = sys_get_temp_dir() . '/shared-rich-parser-' . uniqid('', true);
		$files = [];
		for ($i = 0; $i < 34; $i++) {
			$files[] = $file = $dir . '/F' . $i . '.php';
			FileSystem::write($file, '<?php ' . str_repeat(' ', 94) . "\n");
		}

		try {
			$counting = $this->counting();
			$parser = new SharedRichParser($counting, 256, 3_000);
			foreach ($files as $file) {
				$parser->parseFile($file);
			}

			foreach ($files as $file) {
				$parser->parseFile($file);
			}

			self::assertSame(2, $counting->counts()[self::real($files[0])]);
			self::assertSame(2, $counting->counts()[self::real($files[1])]);
			self::assertSame(2, $counting->counts()[self::real($files[33])]);

			$floor = new CountingParser($this->counting());
			$parser = new SharedRichParser($floor, 256, 1);
			foreach ($files as $file) {
				$parser->parseFile($file);
			}

			$parser->parseFile($files[33]);
			$parser->parseFile($files[2]);
			$parser->parseFile($files[1]);
			self::assertSame(1, $floor->counts()[self::real($files[33])]);
			self::assertSame(1, $floor->counts()[self::real($files[2])]);
			self::assertSame(2, $floor->counts()[self::real($files[1])]);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testARetainedFileOutlivesTheLimit(): void
	{
		$counting = $this->counting();
		$parser = new SharedRichParser($counting, 1);
		$retaining = new RetainingParser($parser);

		$first = $retaining->parseFile(self::First);
		$parser->parseFile(self::Second);
		$parser->parseFile(self::Third);

		self::assertSame($first, $parser->parseFile(self::First));
		self::assertSame($first, $retaining->parseFile(self::First));
		self::assertSame(1, $counting->counts()[self::real(self::First)]);
	}

	public function testAReleasedFileIsKeptWithinTheLimit(): void
	{
		$counting = $this->counting();
		$parser = new SharedRichParser($counting, 2);
		$retaining = new RetainingParser($parser);

		$first = $retaining->parseFile(self::First);
		$second = $retaining->parseFile(self::Second);
		$third = $retaining->parseFile(self::Third);
		$retaining->release();

		self::assertSame($second, $parser->parseFile(self::Second));
		self::assertSame($third, $retaining->parseFile(self::Third));
		self::assertNotSame($first, $parser->parseFile(self::First));
		self::assertSame([
			self::real(self::First) => 2,
			self::real(self::Second) => 1,
			self::real(self::Third) => 1,
		], $counting->counts());
	}

	public function testAFileNoParserReadsHoldsNoStatementsAndNeverThrows(): void
	{
		$parser = new SharedRichParser($this->counting(), 8);

		self::assertSame([], $parser->parseFile(__DIR__ . '/../Fixtures/broken-source.txt'));
		self::assertSame([], $parser->parseFile(__DIR__ . '/../Fixtures/Parse/Missing.php'));
	}

	public function testAnAnalysedFileIsTheAstPhpstanCachedForItsAnalysis(): void
	{
		$counting = $this->counting();
		$cached = $this->cachedParser($counting);
		$parser = new SharedRichParser($counting, 8, 0, $cached, $this->routing([self::First]));

		$analysed = $cached->parseFile(self::First);

		self::assertSame($analysed, $parser->parseFile(self::First));
		self::assertNotSame([], $parser->parseFile(self::Second));
		self::assertSame([
			self::real(self::First) => 1,
			self::real(self::Second) => 1,
		], $counting->counts());
	}

	public function testTwoFilesOfOneSourceNeverShareNodes(): void
	{
		$counting = $this->counting();
		$parser = new SharedRichParser(
			$counting,
			8,
			0,
			$this->cachedParser($counting),
			$this->routing([self::First, self::Twin]),
		);

		$first = $parser->parseFile(self::First);
		$twin = $parser->parseFile(self::Twin);

		self::assertNotSame([], $twin);
		self::assertNotSame($first[0], $twin[0]);
		self::assertSame($twin, $parser->parseFile(self::Twin));
		self::assertSame($first, $parser->parseFile(self::First));
	}

	private function counting(): CountingParser
	{
		$rich = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $rich);

		return new CountingParser($rich);
	}

	private function cachedParser(Parser $inner): CachedParser
	{
		return new CachedParser($inner, 256);
	}

	/**
	 * @param list<string> $analysedFiles
	 */
	private function routing(array $analysedFiles): PathRoutingParser
	{
		$fileHelper = new FileHelper(__DIR__);
		$parser = new PathRoutingParser(
			$fileHelper,
			$this->createMock(Parser::class),
			$this->createMock(Parser::class),
			$this->createMock(Parser::class),
			null,
		);
		$normalized = [];
		foreach ($analysedFiles as $file) {
			$normalized[] = $fileHelper->normalizePath(self::real($file));
		}

		$parser->setAnalysedFiles($normalized);

		return $parser;
	}

	private static function real(string $file): string
	{
		$real = realpath($file);
		self::assertNotFalse($real);

		return $real;
	}

}
