<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Cache;

use OriPhpstan\Nette\Latte\Cache\SimplifiedAstNameScopeCache;
use PHPStan\Cache\CacheStorage;
use PHPStan\File\FileHelper;
use PHPStan\Parser\Parser;
use PHPStan\Parser\PathRoutingParser;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;

final class SimplifiedAstNameScopeCacheTest extends BaseTestCase
{

	private const Analysed = '/app/Analysed.php';

	private const Scanned = '/app/Scanned.php';

	private const TraitFile = '/app/SomeTrait.php';

	/** @var array<string, array{string, mixed}> */
	private array $stored = [];

	public function testMapOfAScannedFileIsStoredApartFromTheMapOfAnAnalysedOne(): void
	{
		$cache = $this->cache([self::Analysed]);

		$cache->save('ftm-' . self::Scanned, 'v8', ['scanned', [self::Scanned => ['h', false]]]);
		$cache->save('ftm-' . self::Analysed, 'v8', ['analysed', [self::Analysed => ['h', false]]]);

		self::assertSame(['ftm-simplified-' . self::Scanned, 'ftm-' . self::Analysed], array_keys($this->stored));
		self::assertSame(['scanned', [self::Scanned => ['h', false]]], $cache->load('ftm-' . self::Scanned, 'v8'));
		self::assertNull($this->cache([self::Analysed, self::Scanned])->load('ftm-' . self::Scanned, 'v8'));
	}

	public function testMapIsNotServedOnceAFileItWasBuiltFromSwitchedItsAst(): void
	{
		$data = ['map', [self::Analysed => ['h', false], self::TraitFile => ['h', false]]];
		$this->cache([self::Analysed])->save('ftm-' . self::Analysed, 'v8', $data);

		self::assertSame($data, $this->cache([self::Analysed])->load('ftm-' . self::Analysed, 'v8'));
		self::assertNull($this->cache([self::Analysed, self::TraitFile])->load('ftm-' . self::Analysed, 'v8'));
	}

	public function testEntryStoredWithoutTheAstFlagsMisses(): void
	{
		$this->stored['ftm-' . self::Analysed] = ['v8', ['map', [self::Analysed => ['h', false]]]];

		self::assertNull($this->cache([self::Analysed])->load('ftm-' . self::Analysed, 'v8'));
	}

	public function testEntryIsInvisibleToAFileTypeMapperReadingTheStorageDirectly(): void
	{
		$this->cache([self::Analysed])->save('ftm-' . self::Analysed, 'v8', ['map', [self::Analysed => ['h', false]]]);

		self::assertNull($this->storage()->load('ftm-' . self::Analysed, 'v8'));
	}

	public function testKeyFileTypeMapperAlreadySegregatedReadsTheSameEntry(): void
	{
		$data = ['map', [self::Scanned => ['h', true]]];
		$this->cache([])->save('ftm-' . self::Scanned, 'v8', $data);

		self::assertSame($data, $this->cache([])->load('ftm-simplified-' . self::Scanned, 'v8'));
		self::assertSame(['ftm-simplified-' . self::Scanned], array_keys($this->stored));
	}

	public function testOtherKeysPassThrough(): void
	{
		$cache = $this->cache([]);
		$cache->save('osfsl-' . self::Scanned . '-presentSymbols', 'v2', ['x']);

		self::assertSame(['x'], $cache->load('osfsl-' . self::Scanned . '-presentSymbols', 'v2'));
		self::assertSame(['osfsl-' . self::Scanned . '-presentSymbols'], array_keys($this->stored));
	}

	/**
	 * @param list<string> $analysedFiles
	 */
	private function cache(array $analysedFiles): SimplifiedAstNameScopeCache
	{
		$parser = new PathRoutingParser(
			new FileHelper('/app'),
			$this->createMock(Parser::class),
			$this->createMock(Parser::class),
			$this->createMock(Parser::class),
			null,
		);
		$parser->setAnalysedFiles($analysedFiles);

		return new SimplifiedAstNameScopeCache($this->storage(), $parser);
	}

	private function storage(): CacheStorage
	{
		$stored = &$this->stored;

		return new class ($stored) implements CacheStorage {

			/** @var array<string, array{string, mixed}> */
			private array $stored;

			/**
			 * @param array<string, array{string, mixed}> $stored
			 */
			public function __construct(array &$stored)
			{
				$this->stored = &$stored;
			}

			/**
			 * @return mixed
			 */
			public function load(string $key, string $variableKey)
			{
				$entry = $this->stored[$key] ?? null;

				return $entry !== null && $entry[0] === $variableKey ? $entry[1] : null;
			}

			/**
			 * @param mixed $data
			 */
			public function save(string $key, string $variableKey, $data): void
			{
				$this->stored[$key] = [$variableKey, $data];
			}

		};
	}

}
