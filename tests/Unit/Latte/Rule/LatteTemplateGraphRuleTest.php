<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use OriPhpstan\Nette\Latte\Rule\LatteAnalyzedFileMarkerCollector;
use OriPhpstan\Nette\Latte\Rule\LatteConventionNameCollector;
use OriPhpstan\Nette\Latte\Rule\LatteTemplateGraphRule;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Parser\Parser;
use PHPStan\Rules\FileRuleError;
use PHPStan\Rules\FixableNodeRuleError;
use PHPStan\Rules\LineRuleError;
use PHPStan\Rules\TipRuleError;
use PHPStan\Testing\PHPStanTestCase;
use PHPUnit\Framework\MockObject\Stub;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryVendorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingAgreeExactPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\FixtureTemplateTypeContainer;
use function realpath;

/**
 * The aggregation seam: the reportable set comes from collected data, and each finding is attributed to its .latte path
 * with ->file().
 */
final class LatteTemplateGraphRuleTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const PairingFixtureDir = __DIR__ . '/../Bridge/Pairing/Fixtures/App';

	private const DiscoveryFixtureRoot = __DIR__ . '/../Bridge/Fixtures';

	private const MappingLoaderFile = __DIR__ . '/../Bridge/Fixtures/presenter-mapping-container-loader.php';

	/**
	 * @group latte2
	 */
	public function testOrphanIsAttributedToTheTemplateFileItself(): void
	{
		$dir = $this->corpus();

		try {
			$errors = $this->rule($dir, true, true)->processNode(
				$this->collectedDataNode(['app/page.latte', 'app/dead.latte', 'app/partial.latte']),
				$this->scope(),
			);

			self::assertCount(2, $errors);

			$dead = $errors[0];
			self::assertSame(TemplateTypeChecker::ORPHAN_IDENTIFIER, $dead->getIdentifier());
			self::assertSame(
				'No analysable render, include or layout path reaches this template file.',
				$dead->getMessage(),
			);
			self::assertInstanceOf(FileRuleError::class, $dead);
			self::assertSame($dir . '/app/dead.latte', $dead->getFile());
			self::assertInstanceOf(LineRuleError::class, $dead);
			self::assertSame(1, $dead->getLine());

			$partial = $errors[1];
			self::assertInstanceOf(FileRuleError::class, $partial);
			self::assertSame($dir . '/app/partial.latte', $partial->getFile());
			self::assertInstanceOf(TipRuleError::class, $partial);
			self::assertSame(
				'Included only from templates that are themselves unreachable: app/dead.latte.',
				$partial->getTip(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * No reported error carries a fix payload: the check under-detects usage, so a fix would delete rendered files.
	 *
	 * @group latte2
	 */
	public function testReportedErrorsCarryNoFixPayload(): void
	{
		$dir = $this->corpus();

		try {
			$errors = $this->rule($dir, true, true)->processNode(
				$this->collectedDataNode(['app/page.latte', 'app/dead.latte', 'app/partial.latte']),
				$this->scope(),
			);

			self::assertNotSame([], $errors);
			foreach ($errors as $error) {
				self::assertNotInstanceOf(FixableNodeRuleError::class, $error);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A setFile() name of a class with no template discovery adds no liveness root.
	 *
	 * @group latte2
	 */
	public function testAConventionNameOfAClassWithoutDiscoveryKeepsTheOrphansReported(): void
	{
		$dir = $this->corpus();

		try {
			$errors = $this->rule($dir, true, true)->processNode(
				$this->collectedDataNode(
					['app/page.latte', 'app/dead.latte', 'app/partial.latte'],
					[[['class' => self::class, 'name' => 'dead']]],
				),
				$this->scope(),
			);

			self::assertCount(2, $errors);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testUncollectedTemplatesAreNeverReported(): void
	{
		$dir = $this->corpus();

		try {
			self::assertSame(
				[],
				$this->rule($dir, true, true)->processNode($this->collectedDataNode([]), $this->scope()),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** Without a store the liveness fixpoint has no roots, so nothing is reported rather than every template. */
	public function testAbsentStoreDirectoryReportsNothingRatherThanEveryTemplate(): void
	{
		$dir = $this->corpus();

		try {
			$storeDir = $dir . '/store';
			self::assertSame(
				[],
				$this->ruleWithStore($dir, new DiscoveryStore($storeDir), true, true)->processNode(
					$this->collectedDataNode(['app/page.latte', 'app/dead.latte', 'app/partial.latte']),
					$this->scope(),
				),
			);
			self::assertDirectoryDoesNotExist($storeDir);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A store whose per-template files carry no records yet reports nothing rather than every template. */
	public function testBootstrappedButUnwrittenStoreReportsNothingRatherThanEveryTemplate(): void
	{
		$dir = $this->corpus();

		try {
			$storeDir = $dir . '/store';
			DiscoveryStore::bootstrap($storeDir, ['app/page.latte', 'app/dead.latte', 'app/partial.latte']);

			self::assertSame(
				[],
				$this->ruleWithStore($dir, new DiscoveryStore($storeDir), true, true)->processNode(
					$this->collectedDataNode(['app/page.latte', 'app/dead.latte', 'app/partial.latte']),
					$this->scope(),
				),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @return array<string, array{bool, bool}>
	 */
	public static function dormancyProvider(): array
	{
		return [
			'analysis off' => [false, true],
			'discovery store off' => [true, false],
		];
	}

	/**
	 * @dataProvider dormancyProvider
	 */
	public function testFlagOffIsFullyDormant(bool $enabled, bool $discoveryStoreEnabled): void
	{
		$dir = $this->corpus();

		try {
			self::assertSame(
				[],
				$this->rule($dir, $enabled, $discoveryStoreEnabled)->processNode(
					$this->collectedDataNode(['app/page.latte', 'app/dead.latte', 'app/partial.latte']),
					$this->scope(),
				),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testAViewSentWithoutATemplateFileIsReportedMissing(): void
	{
		$dir = $this->discoveryCorpus();

		try {
			$reported = $this->discoveryRule($dir)->processNode(
				$this->collectedDataNode(['page.latte']),
				$this->scope(),
			);
			self::assertCount(1, $reported);
			self::assertSame(TemplateTypeChecker::MISSING_IDENTIFIER, $reported[0]->getIdentifier());
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @param list<string> $markerRels
	 * @param list<list<array{class: string, name: string}>> $conventionNameCalls
	 */
	private function collectedDataNode(array $markerRels, array $conventionNameCalls = []): CollectedDataNode
	{
		$data = [];
		if ($markerRels !== []) {
			$data['/project/any.latte'] = [LatteAnalyzedFileMarkerCollector::class => $markerRels];
		}

		if ($conventionNameCalls !== []) {
			$data['/project/app/Caller.php'] = [LatteConventionNameCollector::class => $conventionNameCalls];
		}

		return new CollectedDataNode($data, false);
	}

	private function rule(string $dir, bool $enabled, bool $discoveryStoreEnabled): LatteTemplateGraphRule
	{
		$store = new DiscoveryStore($dir . '/store');
		$store->replaceWith(
			[
				'app/page.latte' => [
					[
						'class' => PairingAgreeExactPresenter::class,
						'view' => 'default',
						'kind' => CandidatePath::KIND_FORMULA,
						'certainty' => Certainty::HAPPENS,
					],
				],
			],
			[],
			[],
		);

		return $this->ruleWithStore($dir, $store, $enabled, $discoveryStoreEnabled);
	}

	private function ruleWithStore(
		string $dir,
		DiscoveryStore $store,
		bool $enabled,
		bool $discoveryStoreEnabled
	): LatteTemplateGraphRule
	{
		$reflectionProvider = self::createReflectionProvider();
		$universe = new LatteUniverse([$dir], $dir);

		$checker = new TemplateTypeChecker(
			new FixtureTemplateTypeContainer(
				$this->recordSource($dir),
				new PairingJudge($reflectionProvider),
				$reflectionProvider,
			),
			$store,
			new TemplateEdgeIndex($universe, TestAdapter::accessor(), null, $store, $discoveryStoreEnabled),
			$universe,
			[$dir . '/app'],
			$enabled,
			$discoveryStoreEnabled,
			false,
		);

		return new LatteTemplateGraphRule(
			TestGuard::latte($enabled, false, $enabled && $discoveryStoreEnabled),
			$checker,
		);
	}

	private function discoveryRule(string $dir): LatteTemplateGraphRule
	{
		$projectRoot = realpath(self::DiscoveryFixtureRoot);
		self::assertNotFalse($projectRoot);

		$store = new DiscoveryStore($dir . '/store');
		$store->replaceWith(
			[
				'page.latte' => [
					[
						'class' => DiscoveryVendorPresenter::class,
						'view' => 'default',
						'kind' => CandidatePath::KIND_FORMULA,
						'certainty' => Certainty::HAPPENS,
					],
				],
			],
			[],
			[],
		);

		$reflectionProvider = self::createReflectionProvider();
		$universe = new LatteUniverse([$dir], $dir);

		$checker = new TemplateTypeChecker(
			new FixtureTemplateTypeContainer(
				$this->recordSource(
					$dir,
					self::DiscoveryFixtureRoot . '/App',
					$projectRoot,
					self::MappingLoaderFile,
				),
				new PairingJudge($reflectionProvider),
				$reflectionProvider,
			),
			$store,
			new TemplateEdgeIndex($universe, TestAdapter::accessor(), null, $store, true),
			$universe,
			// No template lives under this path, so the orphan half contributes nothing here.
			[$dir . '/__no_app_scope__'],
			true,
			true,
			false,
		);

		return new LatteTemplateGraphRule(TestGuard::latte(true, false, true), $checker);
	}

	private function recordSource(
		string $dir,
		?string $appRootDir = null,
		?string $projectRoot = null,
		?string $mappingLoaderFile = null
	): DiscoveryRecordSource
	{
		$appRoot = realpath($appRootDir ?? self::PairingFixtureDir);
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$templateFactoryDefault = new TemplateFactoryDefaultResolver(null);
		$discoveryResolver = new DiscoveryResolver($mappingLoaderFile, [], $projectRoot ?? $appRoot);

		return new DiscoveryRecordSource(
			new PhpFactsCache(new LatteAnalysisCache($dir . '/cache'), $templateFactoryDefault, $discoveryResolver, []),
			new RenderFactsAssembler(
				self::createReflectionProvider(),
				new MethodSummaries($parser),
				[$appRoot],
				$templateFactoryDefault,
				$discoveryResolver,
				ScopeValueTypers::create(self::getContainer()),
			),
		);
	}

	private function discoveryCorpus(): string
	{
		$dir = TempDirectory::path('latte-graphrule-missing-test');
		FileSystem::write($dir . '/page.latte', "body\n");

		return $dir;
	}

	private function corpus(): string
	{
		$dir = TempDirectory::path('latte-graphrule-test');
		FileSystem::write($dir . '/app/page.latte', "body\n");
		FileSystem::write($dir . '/app/dead.latte', "{include 'partial.latte'}\n");
		FileSystem::write($dir . '/app/partial.latte', "body\n");

		return $dir;
	}

	/**
	 * @return Scope&CollectedDataEmitter&NodeCallbackInvoker&DependencyTracker
	 */
	private function scope(): Scope
	{
		/** @var TrackingScope&Stub $scope */
		$scope = $this->createStub(TrackingScope::class);

		return $scope;
	}

}
