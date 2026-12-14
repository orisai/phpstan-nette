<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_keys;
use function dirname;
use function sort;

/**
 * @group latte2
 */
final class TemplateEdgeIndexTest extends BaseTestCase
{

	public function testIncomingEdgesForSharedPartial(): void
	{
		$index = $this->indexForTree();
		$edges = $index->incomingEdges($this->rel('partial.latte'));

		self::assertCount(3, $edges);
		self::assertSame($this->rel('other-root.latte'), $edges[0]['includer']);
		self::assertSame($this->rel('root.latte'), $edges[1]['includer']);
		self::assertSame($this->rel('third-root.latte'), $edges[2]['includer']);
	}

	public function testLayoutEdgeAndReachableBlocks(): void
	{
		$index = $this->indexForTree();
		self::assertCount(1, $index->incomingEdges($this->rel('@layout.latte')));
		self::assertContains('imported', $index->reachableBlockNames($this->rel('importer.latte')));
	}

	public function testMissingTargetNotAnEdgeButVisibleAsOutgoingSite(): void
	{
		$index = $this->indexForTree();
		self::assertSame([], $index->incomingEdges($this->rel('nope.latte')));
		$sites = $index->outgoingSites($this->rel('missing.latte'));
		self::assertFalse($index->targetExists($sites[0]));
	}

	public function testManifestStableAndFoldDeterministic(): void
	{
		self::assertSame($this->indexForTree()->manifest(), $this->indexForTree()->manifest());
		self::assertEquals(
			$this->indexForTree()->incomingEdges($this->rel('partial.latte')),
			$this->indexForTree()->incomingEdges($this->rel('partial.latte')),
		);
	}

	public function testColdFoldEqualsHydratedFoldThroughCache(): void
	{
		$cacheDir = TempDirectory::path('latte-edgeidx-test');

		$cold = $this->indexForTree();
		$warm = $this->indexForTree(new LatteAnalysisCache($cacheDir, 'testv1'));

		self::assertEquals(
			$cold->incomingEdges($this->rel('partial.latte')),
			$warm->incomingEdges($this->rel('partial.latte')),
		);
		self::assertEquals(
			$cold->outgoingSites($this->rel('root.latte')),
			$warm->outgoingSites($this->rel('root.latte')),
		);
		self::assertEquals(
			$cold->outgoingSites($this->rel('missing.latte')),
			$warm->outgoingSites($this->rel('missing.latte')),
		);
		self::assertEquals(
			$cold->reachableBlockNames($this->rel('importer.latte')),
			$warm->reachableBlockNames($this->rel('importer.latte')),
		);

		// A second index instance pointed at the same cache directory must reload the persisted
		// (lowered) blob rather than recompute - the round trip through cache is exact, not just
		// equal by accident.
		$reloaded = $this->indexForTree(new LatteAnalysisCache($cacheDir, 'testv1'));
		self::assertEquals(
			$warm->incomingEdges($this->rel('partial.latte')),
			$reloaded->incomingEdges($this->rel('partial.latte')),
		);
	}

	/** An engine with another syntax reads the source again, never the facts the default syntax stored. */
	public function testAnotherHarvestedEngineReadsTheFactsAgain(): void
	{
		$cacheDir = $this->isolatedDir('latte-edgeidx-salt');
		$root = dirname(__DIR__, 4);
		$universe = new LatteUniverse([$this->treeDir()], dirname(__DIR__, 3));
		$loader = InstalledVersionsGuard::latteMajor() === 2
			? $root . '/tests/Integration/Latte/Latte2/Fixtures/engine-loader-text-double.php'
			: $root . '/tests/Unit/Latte/Customs/Latte3/Fixtures/engine-loader-text-double.php';
		$double = TestAdapter::accessor(TestAdapter::harvester(new EngineSource(null, $loader), $universe));
		$file = $this->treeDir() . '/root.latte';

		try {
			$plain = $this->indexForTree(new LatteAnalysisCache($cacheDir, 'testv1'))->factsFor($file);
			self::assertNotSame([], $plain->getIncludeSites());
			self::assertSame(
				[],
				(new TemplateEdgeIndex($universe, $double, new LatteAnalysisCache($cacheDir, 'testv1')))
					->factsFor($file)
					->getIncludeSites(),
			);
			self::assertEquals(
				$plain,
				$this->indexForTree(new LatteAnalysisCache($cacheDir, 'testv1'))->factsFor($file),
			);
		} finally {
			FileSystem::delete($cacheDir);
		}
	}

	public function testReachableBlockNamesThroughLayoutChain(): void
	{
		$index = $this->indexForTree();

		self::assertSame(['content'], $index->reachableBlockNames($this->rel('child.latte')));
	}

	public function testReachableBlockNamesCycleGuarded(): void
	{
		$index = $this->indexForTree();

		self::assertSame(['aBlock', 'bBlock'], $index->reachableBlockNames($this->rel('cycle-a.latte')));
		self::assertSame(['aBlock', 'bBlock'], $index->reachableBlockNames($this->rel('cycle-b.latte')));
	}

	public function testEmbedAndSandboxEdgeKinds(): void
	{
		$index = $this->indexForTree();
		$sites = $index->outgoingSites($this->rel('importer.latte'));

		$byTag = [];
		foreach ($sites as $site) {
			$byTag[$site->getTag()] = $site;
		}

		self::assertSame(IncludeTarget::KIND_STATIC_FILE, $byTag['embed']->getKind());
		self::assertTrue($index->targetExists($byTag['embed']));
		self::assertSame(IncludeTarget::KIND_STATIC_FILE, $byTag['sandbox']->getKind());
		self::assertTrue($index->targetExists($byTag['sandbox']));
	}

	public function testDynamicIncludeIsNeitherAnEdgeNorATarget(): void
	{
		$index = $this->indexForTree();
		$sites = $index->outgoingSites($this->rel('dynamic.latte'));

		self::assertCount(1, $sites);
		self::assertSame(IncludeTarget::KIND_DYNAMIC, $sites[0]->getKind());
		self::assertFalse($index->targetExists($sites[0]));
	}

	public function testFactsForMissingFileDegradesToEmptyFacts(): void
	{
		$index = $this->indexForTree();

		$facts = $index->factsFor($this->treeDir() . '/does-not-exist.latte');

		self::assertSame([], $facts->getIncludeSites());
		self::assertSame([], $facts->getBlockNames());
	}

	public function testIncludeBlockJoinsLayoutChainForReachableBlocks(): void
	{
		// An isolated corpus keeps the edge counts the shared tree's tests assert.
		$tempDir = TempDirectory::path('latte-includeblock-test');
		FileSystem::write($tempDir . '/includer.latte', "{includeblock 'included.latte'}\n");
		FileSystem::write($tempDir . '/included.latte', "{block shared}x{/block}\n");

		try {
			$universe = new LatteUniverse([$tempDir], $tempDir);
			$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());

			self::assertSame(['shared'], $index->reachableBlockNames('includer.latte'));
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	/** A slot declared only by a template extending the layout is reachable through the extender union. */
	public function testReachableBlockNamesIncludesExtenderDeclaredSlot(): void
	{
		$tempDir = $this->isolatedDir('latte-extender-slot');
		FileSystem::write($tempDir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($tempDir . '/page.latte', "{layout 'layout.latte'}\n{block slot}x{/block}\n");

		try {
			self::assertContains('slot', $this->isolatedIndex($tempDir)->reachableBlockNames('layout.latte'));
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	public function testReachableBlockNamesStillExcludesUndeclaredSlot(): void
	{
		$tempDir = $this->isolatedDir('latte-extender-slot-negative');
		FileSystem::write($tempDir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($tempDir . '/page.latte', "{layout 'layout.latte'}\n{block other}x{/block}\n");

		try {
			self::assertNotContains('slot', $this->isolatedIndex($tempDir)->reachableBlockNames('layout.latte'));
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	public function testReachableBlockNamesIncludesTransitiveGrandchildSlot(): void
	{
		$tempDir = $this->isolatedDir('latte-extender-slot-transitive');
		FileSystem::write($tempDir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($tempDir . '/middle.latte', "{layout 'layout.latte'}\n");
		FileSystem::write($tempDir . '/grandchild.latte', "{layout 'middle.latte'}\n{block slot}x{/block}\n");

		try {
			self::assertContains('slot', $this->isolatedIndex($tempDir)->reachableBlockNames('layout.latte'));
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	/** The origin of a block reached through the {layout} walk names the defining file, not the includer. */
	public function testReachableBlockOriginsResolvesAncestorDefiner(): void
	{
		$index = $this->indexForTree();

		self::assertSame(
			[$this->rel('@layout.latte')],
			$index->reachableBlockOrigins($this->rel('child.latte'))['content'] ?? [],
		);
	}

	public function testReachableBlockNamesAndOriginsAgreeOnKnownNames(): void
	{
		$index = $this->indexForTree();

		self::assertSame(
			$index->reachableBlockNames($this->rel('importer.latte')),
			array_keys($index->reachableBlockOrigins($this->rel('importer.latte'))),
		);
	}

	public function testReachableBlockOriginsResolvesImportedDefiner(): void
	{
		$index = $this->indexForTree();

		self::assertSame(
			[$this->rel('blocks.latte')],
			$index->reachableBlockOrigins($this->rel('importer.latte'))['imported'] ?? [],
		);
	}

	public function testReachableBlockOriginsEmptyForUnknownName(): void
	{
		$index = $this->indexForTree();

		self::assertSame([], $index->reachableBlockOrigins($this->rel('importer.latte'))['ghost'] ?? []);
	}

	public function testReachableBlockOriginsListsEveryExtenderDeclaringTheSameSlot(): void
	{
		$tempDir = $this->isolatedDir('latte-extender-slot-ambiguous');
		FileSystem::write($tempDir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($tempDir . '/page-a.latte', "{layout 'layout.latte'}\n{block slot}a{/block}\n");
		FileSystem::write($tempDir . '/page-b.latte', "{layout 'layout.latte'}\n{block slot}b{/block}\n");

		try {
			$origins = $this->isolatedIndex($tempDir)->reachableBlockOrigins('layout.latte')['slot'] ?? [];
			sort($origins);

			self::assertSame(['page-a.latte', 'page-b.latte'], $origins);
		} finally {
			FileSystem::delete($tempDir);
		}
	}

	private function isolatedDir(string $prefix): string
	{
		return TempDirectory::path($prefix . '-test');
	}

	private function isolatedIndex(string $dir): TemplateEdgeIndex
	{
		return new TemplateEdgeIndex(new LatteUniverse([$dir], $dir), TestAdapter::accessor());
	}

	private function indexForTree(?LatteAnalysisCache $cache = null): TemplateEdgeIndex
	{
		$universe = new LatteUniverse([$this->treeDir()], dirname(__DIR__, 3));

		return new TemplateEdgeIndex($universe, TestAdapter::accessor(), $cache);
	}

	private function treeDir(): string
	{
		return __DIR__ . '/Fixtures/tree';
	}

	private function rel(string $basename): string
	{
		return ProjectRelativePath::relativize(dirname(__DIR__, 3), $this->treeDir() . '/' . $basename);
	}

}
