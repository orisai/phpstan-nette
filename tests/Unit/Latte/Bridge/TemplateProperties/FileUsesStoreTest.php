<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUses;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUsesReader;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUsesStore;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\TestCode;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sprintf;

final class FileUsesStoreTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const WRITING = '<?php final class A { public function b(\App\Child $c): void { $c->template->%s = 1; } }';

	private string $directory;

	private Cache $cache;

	protected function setUp(): void
	{
		parent::setUp();
		$this->directory = TempDirectory::path('file-uses');
		$this->cache = new Cache(new MemoryCacheStorage());
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->directory);
		parent::tearDown();
	}

	public function testAFileIsReadOncePerContentForEveryProcess(): void
	{
		$file = $this->write('A.php', self::written('first'));

		$first = new OpenQuestions();
		self::assertSame(['first'], self::names($this->store($first)->of($file)));
		$second = new OpenQuestions();
		self::assertSame(['first'], self::names($this->store($second)->of($file)));
		self::assertSame([1, 0], [self::reads($first), self::reads($second)]);

		$this->write('A.php', self::written('changed'));
		$third = new OpenQuestions();
		self::assertSame(['changed'], self::names($this->store($third)->of($file)));
		self::assertSame(1, self::reads($third));
	}

	public function testAFileThatDoesNotParseHasNoUses(): void
	{
		self::assertNull($this->store(new OpenQuestions())->of($this->write('Broken.php', '<?php class {')));
	}

	public function testAWorkerStoresTheUsesOfTheFilesOfTemplatesAndControls(): void
	{
		$questions = new OpenQuestions();
		$testCode = self::getContainer()->getService('orisai.nette.component.testCode');
		self::assertInstanceOf(TestCode::class, $testCode);
		$reader = new FileUsesReader($this->store($questions), $testCode);

		$reader->store($this->write('Model.php', '<?php final class Model { public int $count = 0; }'));
		$reader->store($this->write('default.latte', '{$template}'));
		self::assertSame(0, self::reads($questions));

		$reader->store($this->write('A.php', self::written('a')));
		$reader->store($this->write('B.php', '<?php class B { function createComponentC(): C { return new C(); } }'));
		self::assertSame(2, self::reads($questions));

		$reader->read($this->write('D.php', self::written('d')));
		$reader->finish();
		self::assertSame(2, self::reads($questions));
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../../../../extension.neon'];
	}

	private function store(OpenQuestions $questions): FileUsesStore
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);

		return new FileUsesStore($parser, $this->cache, new FileHashes(), $questions);
	}

	private function write(string $name, string $code): string
	{
		$file = $this->directory . '/' . $name;
		FileSystem::write($file, $code);

		return $file;
	}

	private static function written(string $variable): string
	{
		return sprintf(self::WRITING, $variable);
	}

	private static function reads(OpenQuestions $questions): int
	{
		return $questions->computations()['file uses'] ?? 0;
	}

	/**
	 * @return list<string>
	 */
	private static function names(?FileUses $uses): array
	{
		self::assertNotNull($uses);

		return $uses->templateWrites()[0]['names'];
	}

}
