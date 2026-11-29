<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Tracing\Support\SourceTokenDigest;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function clearstatcache;
use function filemtime;
use function filesize;
use function getmypid;
use function glob;
use function sys_get_temp_dir;
use function touch;
use function uniqid;
use const PHP_VERSION_ID;

final class TokenFactsStoreTest extends BaseTestCase
{

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dir = sys_get_temp_dir() . '/token-facts-store-' . getmypid() . '-' . uniqid();
		FileSystem::createDir($this->dir . '/src');
		FileSystem::write(
			$this->dir . '/src/A.php',
			"<?php\nnamespace App;\nfinal class A { public function a(): int { return 1; } }\n",
		);
		FileSystem::write($this->dir . '/src/B.php', "<?php\nnamespace App;\ninterface B {}\ntrait T {}\n");
		FileSystem::write($this->dir . '/src/script.php', "<?php\necho 'x';\n");
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);

		parent::tearDown();
	}

	public function testAWarmRunTokenisesNoUnchangedFile(): void
	{
		$cold = $this->analysisRun();
		self::assertSame(3, $cold['tokenised']);

		$warm = $this->analysisRun();
		self::assertSame(0, $warm['tokenised']);
		self::assertSame($cold['facts'], $warm['facts']);
		self::assertSame($this->unpersisted(), $warm['facts']);
	}

	public function testAnotherCodeVersionTokenisesAgainAndKeepsOneStore(): void
	{
		self::assertSame(3, $this->analysisRun('a')['tokenised']);
		self::assertSame(0, $this->analysisRun('a')['tokenised']);
		self::assertSame(3, $this->analysisRun('b')['tokenised']);
		self::assertSame(0, $this->analysisRun('b')['tokenised']);
		$stores = glob($this->dir . '/store/token-facts-' . PHP_VERSION_ID . '-*.ser');
		self::assertNotFalse($stores);
		self::assertCount(1, $stores);
	}

	public function testOneFileIsTokenisedOnceForBothQuestions(): void
	{
		$store = new TokenFactsStore();
		$store->digestOf($this->dir . '/src/A.php');
		$store->declarationsIn($this->dir . '/src/A.php');
		$store->digestOf($this->dir . '/src/A.php');

		self::assertSame(1, $store->tokenisedFiles());
	}

	public function testAFileMentionsTheNamesItsCodeAndItsNameLikeStringsSpell(): void
	{
		$file = $this->dir . '/src/Mentions.php';
		FileSystem::write($file, <<<'PHP'
<?php
namespace App;
use Lib\Used;
// comment_only()
call_user_func('spx_profiler_stop');
$c = '\\Dom\\Unstubbed';
$t = 'not a name';
new \Foo\Bar();
echo PHP_EOL;

PHP);
		$store = new TokenFactsStore();

		foreach (['spx_profiler_stop', 'dom\\unstubbed', 'unstubbed', 'bar', 'used', 'php_eol', 'app'] as $name) {
			self::assertTrue($store->mentions($file, $name), $name);
		}

		// PHP 7.4 lexes a qualified name in code as its segments.
		if (PHP_VERSION_ID >= 8_00_00) {
			self::assertTrue($store->mentions($file, 'foo\\bar'));
			self::assertTrue($store->mentions($file, 'lib\\used'));
		}

		foreach (['comment_only', 'not a name', 'not', 'spx'] as $name) {
			self::assertFalse($store->mentions($file, $name), $name);
		}
	}

	public function testAnEditedFileIsTokenisedAgainAndAnswersLikeAColdRun(): void
	{
		$this->analysisRun();
		FileSystem::write(
			$this->dir . '/src/A.php',
			"<?php\nnamespace App;\nfinal class A { public function a(): int { return 2; } }\n",
		);

		$warm = $this->analysisRun();
		self::assertSame(1, $warm['tokenised']);
		self::assertSame($this->unpersisted(), $warm['facts']);
	}

	public function testAddedAndDeletedFilesAnswerLikeAColdRun(): void
	{
		$this->analysisRun();
		FileSystem::write($this->dir . '/src/C.php', "<?php\nnamespace App;\nabstract class C {}\n");
		FileSystem::delete($this->dir . '/src/B.php');

		$warm = $this->analysisRun();
		self::assertSame(1, $warm['tokenised']);
		self::assertSame($this->unpersisted(), $warm['facts']);
		self::assertSame(SourceTokenDigest::MISSING, $warm['facts']['B.php'][0]);
		self::assertSame([], $warm['facts']['B.php'][1]);
	}

	public function testATouchedFileWithTheSameContentIsNotTokenisedAgain(): void
	{
		$this->analysisRun();
		touch($this->dir . '/src/A.php', (int) filemtime($this->dir . '/src/A.php') + 10);
		clearstatcache();

		$warm = $this->analysisRun();
		self::assertSame(0, $warm['tokenised']);
		self::assertSame($this->unpersisted(), $warm['facts']);
	}

	public function testAContentChangeKeepingSizeAndMtimeIsSeen(): void
	{
		$file = $this->dir . '/src/A.php';
		$this->analysisRun();
		$mtime = (int) filemtime($file);
		$size = filesize($file);

		FileSystem::write($file, "<?php\nnamespace App;\nfinal class Z { public function a(): int { return 1; } }\n");
		touch($file, $mtime);
		clearstatcache();
		self::assertSame($size, filesize($file));
		self::assertSame($mtime, filemtime($file));

		$warm = $this->analysisRun();
		self::assertSame(1, $warm['tokenised']);
		self::assertSame($this->unpersisted(), $warm['facts']);
		self::assertSame([['App\Z', true]], $warm['facts']['A.php'][1]);
	}

	public function testAnUnreadableStoreReadsAsEmpty(): void
	{
		$this->analysisRun();
		foreach ((array) glob($this->dir . '/store/*') as $file) {
			FileSystem::write((string) $file, 'not serialized');
		}

		$warm = $this->analysisRun();
		self::assertSame(3, $warm['tokenised']);
		self::assertSame($this->unpersisted(), $warm['facts']);
	}

	public function testAFlushForgetsDeletedFiles(): void
	{
		$this->analysisRun();
		FileSystem::delete($this->dir . '/src/B.php');
		FileSystem::write($this->dir . '/src/C.php', "<?php\nclass C {}\n");
		$this->analysisRun();
		FileSystem::write($this->dir . '/src/B.php', "<?php\nnamespace App;\ninterface B {}\ntrait T {}\n");

		self::assertSame(1, $this->analysisRun()['tokenised']);
	}

	/**
	 * @return array{tokenised: int, facts: array<string, array{string, list<array{string, bool}>}>}
	 */
	private function analysisRun(?string $codeVersion = null): array
	{
		$store = new TokenFactsStore($this->dir . '/store', null, $codeVersion);
		$facts = $this->facts($store);
		$store->flush();

		return ['tokenised' => $store->tokenisedFiles(), 'facts' => $facts];
	}

	/**
	 * @return array<string, array{string, list<array{string, bool}>}>
	 */
	private function unpersisted(): array
	{
		return $this->facts(new TokenFactsStore());
	}

	/**
	 * @return array<string, array{string, list<array{string, bool}>}>
	 */
	private function facts(TokenFactsStore $store): array
	{
		$facts = [];
		foreach (['A.php', 'B.php', 'C.php', 'script.php'] as $name) {
			$file = $this->dir . '/src/' . $name;
			$facts[$name] = [$store->digestOf($file), $store->declarationsIn($file)];
		}

		return $facts;
	}

}
