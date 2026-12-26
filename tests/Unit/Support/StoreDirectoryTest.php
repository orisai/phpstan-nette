<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\ComputationClaim;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Support\StoreDirectory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Unit\Support\Fixtures\RivalDirectories;
use function glob;
use function is_dir;

/**
 * Workers writing the first entries of a store at the same time create its directory together, and none loses an entry.
 */
final class StoreDirectoryTest extends BaseTestCase
{

	private string $root;

	private string $rivals;

	protected function setUp(): void
	{
		parent::setUp();
		$this->root = TempDirectory::path('store-directory');
		FileSystem::createDir($this->root);
		$this->rivals = RivalDirectories::register($this->root);
	}

	protected function tearDown(): void
	{
		RivalDirectories::unregister();
		FileSystem::delete($this->root);
		parent::tearDown();
	}

	public function testMissingLevelsAreCreated(): void
	{
		self::assertTrue(StoreDirectory::create($this->root . '/a/b'));
		self::assertTrue(is_dir($this->root . '/a/b'));
		self::assertTrue(StoreDirectory::create($this->root . '/a/b'));
	}

	public function testLevelsAnotherProcessCreatesFirstAreNoFailure(): void
	{
		self::assertTrue(StoreDirectory::create($this->rivals . '/a/b/c'));
		self::assertTrue(is_dir($this->root . '/a/b/c'));
	}

	public function testADirectoryBelowAFileCannotBeCreated(): void
	{
		FileSystem::write($this->root . '/file', '');

		self::assertFalse(StoreDirectory::create($this->root . '/file/a/b'));
	}

	public function testTheFirstEntryOfTheLatteStoreIsKept(): void
	{
		(new LatteAnalysisCache($this->rivals . '/latte/store', 'test'))
			->writeContentAddressed('hash', 'unit', ['facts']);

		$later = new LatteAnalysisCache($this->rivals . '/latte/store', 'test');
		self::assertSame(['facts'], $later->readContentAddressed('hash', 'unit'));
	}

	public function testTheFirstValueComputedUnderALockOfTheLatteStoreIsLocked(): void
	{
		(new LatteAnalysisCache($this->rivals . '/latte/store', 'test'))
			->rememberByManifest('kind', 'manifest', static fn (): array => ['facts']);

		self::assertCount(1, (array) glob($this->root . '/latte/store/vtest/*.lock'));
	}

	public function testTheFirstEntryOfTheFormsStoreIsKept(): void
	{
		(new FormShapeCache($this->rivals . '/forms/store', null, 'test'))->storeValidated('key', 'shape', []);

		$later = new FormShapeCache($this->rivals . '/forms/store', null, 'test');
		self::assertSame('shape', $later->rememberValidated('key', static fn (): array => [null, null]));
	}

	public function testTheFirstRegistrationIndexOfTheFormsStoreIsLocked(): void
	{
		(new FormShapeCache($this->rivals . '/forms/store', null, 'test'))
			->rememberRegistrationIndex('manifest', static fn (): array => ['m' => []]);

		self::assertCount(1, (array) glob($this->root . '/forms/store/*/*.lock'));
	}

	public function testTheFirstValueClaimedInTheFormsStoreIsComputedByOneProcess(): void
	{
		$cache = new FormShapeCache($this->rivals . '/forms/store', null, 'test');
		$peer = new FormShapeCache($this->rivals . '/forms/store', null, 'test');

		$claim = $cache->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS, false);
		self::assertInstanceOf(ComputationClaim::class, $claim);
		self::assertFalse($peer->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS, false));

		$cache->storeValidated('key', 'shape', []);
		$cache->release($claim);

		$later = new FormShapeCache($this->rivals . '/forms/store', null, 'test');
		$late = $later->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS, false);
		self::assertInstanceOf(ComputationClaim::class, $late);
		self::assertSame('shape', $later->readValidated('key'));
		$later->release($late);
	}

}
