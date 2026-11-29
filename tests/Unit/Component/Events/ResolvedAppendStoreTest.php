<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events;

use ArrayObject;
use LogicException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Tracing\Events\ResolvedAppend;
use OriPhpstan\Nette\Component\Tracing\Events\ResolvedAppendStore;
use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\Testing\PHPStanTestCase;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sys_get_temp_dir;
use function uniqid;

// The classes of an append are resolved once: a later run validates them by the content of the files they were
// resolved from and the classes found absent, and resolves again only when one of those changed.
final class ResolvedAppendStoreTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private string $file;

	protected function setUp(): void
	{
		parent::setUp();
		$this->file = sys_get_temp_dir() . '/' . uniqid('resolved-append-', true) . '.php';
		FileSystem::write($this->file, '<?php');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->file);
		parent::tearDown();
	}

	public function testAKeptResolutionIsServedWhileItsFilesAreUnchanged(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$resolutions = new ArrayObject();
		$resolve = function () use ($resolutions): ResolvedAppend {
			$resolutions->append(true);

			return new ResolvedAppend(['Grid'], [$this->file], ['Grid' => ['grid']], [$this->file], ['MissingClass']);
		};

		$first = $this->store($cache)->remember('key', $resolve);
		$this->store($cache)->remember('key', $resolve);
		self::assertCount(1, $resolutions);
		self::assertSame($first->toArray(), $this->store($cache)->remember('key', $resolve)->toArray());
		self::assertCount(1, $resolutions);

		FileSystem::write($this->file, '<?php // edited');
		$this->store($cache)->remember('key', $resolve);
		self::assertCount(2, $resolutions);
		$this->store($cache)->remember('key', $resolve);
		self::assertCount(2, $resolutions);
	}

	// A resolution reusing an answer computed with a question cut has that cut beneath it on every resolution: it is not
	// stored, kept for the process when resolved with no question open, and resolved once.
	public function testAResolutionWithACutBeneathItOnEveryResolutionIsResolvedOnce(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$questions = new OpenQuestions();
		$resolutions = new ArrayObject();
		$resolve = function () use ($resolutions, $questions): ResolvedAppend {
			$resolutions->append(true);
			if ($resolutions->count() > 5) {
				throw new LogicException('resolved without end');
			}

			$questions->reuse(['cycle member']);

			return new ResolvedAppend(['Grid'], [$this->file], [], [$this->file], []);
		};

		$store = new ResolvedAppendStore($cache, self::createReflectionProvider(), null, null, $questions);
		$store->remember('key', $resolve);
		$store->remember('key', $resolve);
		self::assertCount(1, $resolutions);

		$this->store($cache)->remember('key', $resolve);
		self::assertCount(2, $resolutions);
	}

	public function testAClassFoundAbsentThatExistsResolvesAgain(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$resolutions = new ArrayObject();
		$resolve = static function () use ($resolutions): ResolvedAppend {
			$resolutions->append(true);

			return new ResolvedAppend([], [], [], [], [stdClass::class]);
		};

		$this->store($cache)->remember('key', $resolve);
		$this->store($cache)->remember('key', $resolve);
		self::assertCount(2, $resolutions);
	}

	private function store(Cache $cache): ResolvedAppendStore
	{
		return new ResolvedAppendStore($cache, self::createReflectionProvider());
	}

}
