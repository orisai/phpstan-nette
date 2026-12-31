<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Cache;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Forms\Cache\ComputationClaim;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Trace\Support\ComputedOnce;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;

/**
 * One process claims the computing of a value its peers wait for; two caches over one directory stand for two processes.
 */
final class ComputationClaimTest extends BaseTestCase
{

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('orisai-computation-claim');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testAPeerIsRefusedAClaimedValueUntilItIsReleased(): void
	{
		$cache = $this->cache();
		$peer = $this->cache();
		$claim = $cache->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS);
		self::assertInstanceOf(ComputationClaim::class, $claim);

		self::assertFalse($peer->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS, false));
		$other = $peer->claim('other', FormShapeCache::CLAIM_OUTSIDE_ADDS, false);
		self::assertInstanceOf(ComputationClaim::class, $other);
		$peer->release($other);

		self::assertNull($peer->readValidated('key'));
		self::assertFalse($peer->isKept('key'));
		$cache->storeValidated('key', 'value', []);
		$cache->release($claim);

		$late = $peer->claim('key', FormShapeCache::CLAIM_OUTSIDE_ADDS, false);
		self::assertInstanceOf(ComputationClaim::class, $late);
		self::assertSame('value', $peer->readValidated('key'));
		self::assertTrue($peer->isKept('key'));
		$peer->release($late);
	}

	/** Two processes waiting for a value the other holds would never end. */
	public function testAHolderWaitsOnlyForAHigherRank(): void
	{
		$cache = $this->cache();
		$joined = $cache->claim('joined', FormShapeCache::CLAIM_JOINED_ANSWER);
		self::assertInstanceOf(ComputationClaim::class, $joined);
		self::assertNull($cache->claim('other joined', FormShapeCache::CLAIM_JOINED_ANSWER));

		$outside = $cache->claim('outside', FormShapeCache::CLAIM_OUTSIDE_ADDS);
		self::assertInstanceOf(ComputationClaim::class, $outside);
		self::assertNull($cache->claim('other outside', FormShapeCache::CLAIM_OUTSIDE_ADDS));
		self::assertNull($cache->claim('other joined', FormShapeCache::CLAIM_JOINED_ANSWER));
		$cache->release($outside);

		self::assertNull($cache->claim('other joined', FormShapeCache::CLAIM_JOINED_ANSWER));
		$cache->release($joined);
		self::assertInstanceOf(
			ComputationClaim::class,
			$cache->claim('other joined', FormShapeCache::CLAIM_JOINED_ANSWER),
		);
	}

	public function testAClaimedValueIsReadAgain(): void
	{
		$cache = $this->cache();
		$peer = $this->cache();
		$compute = static function (): array {
			self::fail('The peer kept the value.');
		};
		$claims = 0;
		$claim = static function () use ($peer, &$claims): bool {
			$claims++;
			$peer->storeValidated('key', 'value', []);

			return true;
		};

		self::assertSame('value', $cache->rememberValidated('key', $compute, null, $claim));
		self::assertSame('value', $cache->rememberValidated('key', $compute, null, $claim));
		self::assertSame(1, $claims);

		// Read again only once, and not where there is no claim.
		$computed = static fn (): array => ['computed', null];
		self::assertSame('computed', $cache->rememberValidated('other', $computed, null, static fn (): bool => true));
		self::assertSame('computed', $cache->rememberValidated('other', $computed, null, static fn (): bool => false));
	}

	/** A caller computing under a lock of its own (ComputedOnce::withoutWaiting()) computes what a peer computes. */
	public function testNoProcessWaitsUnderALockOfItsCaller(): void
	{
		$once = new ComputedOnce($this->dir . '/locks');
		$cache = new FormShapeCache($this->dir . '/store', null, 'code', null, [], [], [], '', '', '', null, $once);
		$peer = $this->cache();
		$held = $peer->claim('key', FormShapeCache::CLAIM_ANSWER);
		self::assertInstanceOf(ComputationClaim::class, $held);

		$once->withoutWaiting(static function () use ($cache): void {
			self::assertNull($cache->claim('key', FormShapeCache::CLAIM_ANSWER));
			self::assertFalse($cache->claim('key', FormShapeCache::CLAIM_ANSWER, false));
			$free = $cache->claim('other', FormShapeCache::CLAIM_ANSWER);
			self::assertInstanceOf(ComputationClaim::class, $free);
			$cache->release($free);
		});
		$peer->release($held);
	}

	public function testNoProcessWaitsForAValueThatCannotBeKept(): void
	{
		$file = $this->dir . '/read.php';
		FileSystem::write($file, '<?php');
		$cache = $this->cache();
		self::assertFalse($cache->isUnkept('key'));
		$cache->markUnkept('key', [$file => (string) $cache->recorder()->hash($file)]);

		self::assertTrue($this->cache()->isUnkept('key'));
		self::assertNull($this->cache()->claim('key', FormShapeCache::CLAIM_JOINED_ANSWER));

		FileSystem::write($file, '<?php changed();');
		self::assertFalse($this->cache()->isUnkept('key'));
	}

	/** The process that stored a value knows it is kept without reading it back. */
	public function testAValueOfTheProcessIsKeptWithoutReadingIt(): void
	{
		$cache = $this->cache();
		$cache->storeValidated('key', 'value', []);
		foreach (Finder::findFiles('*.ser')->from($this->dir) as $file) {
			FileSystem::write((string) $file, 'broken');
		}

		self::assertTrue($cache->isKept('key'));
		self::assertFalse(@$this->cache()->isKept('key'));

		$cache->clear();
		self::assertFalse($cache->isKept('key'));
	}

	public function testAValueThatCannotBeWrittenIsNotKept(): void
	{
		FileSystem::write($this->dir . '/store', 'a file where the store would be');
		$cache = $this->cache();
		$cache->storeValidated('key', 'value', []);

		self::assertFalse($cache->isKept('key'));
	}

	private function cache(): FormShapeCache
	{
		return new FormShapeCache($this->dir . '/store', null, 'code');
	}

}
