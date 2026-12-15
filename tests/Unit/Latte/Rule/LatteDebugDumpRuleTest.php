<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Customs\EngineSource;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteDebugDumpRule;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\NodeCallbackInvoker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersion;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Type;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConditionalCertaintyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryMethodlessPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileOpaquePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryTemplatesPathControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryVendorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DynamicViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\DumpedFilterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterHelpers;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureTemplatesPathControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\GetTemplateOnlySurfaceFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LifecycleViewsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OverwriteOrderViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteLiteralPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteNoArgPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteNonLiteralArgPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SamplePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileConditionalPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileConventionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileOpaquePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ShutdownOnlyViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SwitchViewsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetOne;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetThree;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetTwo;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassPhpdocOverridePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassRepeatedObservationPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedNameOnlyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\Filters\DumpedRenderContextControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingBaseTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingChildTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingConventionDelegatingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingConventionDynamicControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingDefaultsSilentPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingDualChannelControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingNarrowerDeclarationPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingNonQualifyingService;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingUnrelatedTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingVanishedCachePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixtureTemplateTypeCustoms;
use function class_exists;
use function dirname;
use function implode;
use function is_dir;
use function realpath;
use function sprintf;

/**
 * The debug-dump rule over a ContextResolver, TemplateEdgeIndex and LatteUniverse built by hand against a fixture
 * directory, with a stubbed Scope.
 */
final class LatteDebugDumpRuleTest extends BaseTestCase
{

	/**
	 * A string literal naming a class reflection cannot resolve, as cache-loaded facts carry it after the class is
	 * deleted.
	 */
	private const VanishedTemplateClass = 'Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Pairing\\Fixtures\\App\\PairingVanishedTemplateReplica';

	private const MappingLoaderFile = __DIR__ . '/../Bridge/Fixtures/presenter-mapping-container-loader.php';

	private const DiscoveryFormulas = [
		FixtureTemplatesPathControlBase::class => 'dirname-templates-lcfirst',
	];

	/**
	 * @group latte2
	 */
	public function testDumpIncludersReportsExactZeroEdgeTextForAFileWithNoIncomingEdges(): void
	{
		$dir = $this->isolatedDir('zero-edge');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteIncluders'),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
			self::assertSame(
				'no incoming Latte edges (convention-wired? PHP-side wiring is invisible until phase 3)',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * Bare {do dumpLatteIncluders()} resolves to the unqualified function name in the compiled class and matches like
	 * the qualified one.
	 *
	 * @group latte2
	 */
	public function testDumpIncludersMatchesTheBareUnqualifiedFunctionName(): void
	{
		$dir = $this->isolatedDir('bare-zero-edge');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('dumpLatteIncluders'),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'no incoming Latte edges (convention-wired? PHP-side wiring is invisible until phase 3)',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpIncludersListsEachIncomingEdgeWithItsIncluderContextCount(): void
	{
		$dir = $this->isolatedDir('one-edge');
		FileSystem::write($dir . '/includer.latte', "{include 'included.latte'}\n");
		FileSystem::write($dir . '/included.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteIncluders'),
				$this->scopeForFile($dir . '/included.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame('includer.latte:1 (include) - 1 context(s)', $errors[0]->getMessage());
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpVarOriginReportsChainTypeProvenanceAndUnionPerContext(): void
	{
		$dir = $this->isolatedDir('var-origin');
		FileSystem::write(
			$dir . '/includer-a.latte',
			"{varType Exception \$x}\n{include 'target.latte', x => \$x}\n",
		);
		FileSystem::write(
			$dir . '/includer-b.latte',
			"{varType RuntimeException \$x}\n{include 'target.latte', x => \$x}\n",
		);
		FileSystem::write($dir . '/target.latte', "irrelevant\n");

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$resolver = new ContextResolver(
				$edgeIndex,
				$universe,
				new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
			);
			$rule = new LatteDebugDumpRule(
				TestGuard::latte(),
				$resolver,
				$edgeIndex,
				$universe,
			);

			$sorted = TemplateContext::sortByHash($resolver->contextsFor('target.latte'));
			self::assertCount(2, $sorted, 'fixture must produce exactly two distinct contexts for $x');

			// Literal, not derived via the same algorithm describeUnion() itself runs (a shared bug
			// in both copies would otherwise go undetected) - order pinned empirically: context-hash
			// sort is deterministic but not alphabetical, matching LatteDebugDumpIntegrationTest's
			// identical two-class fixture.
			$union = 'RuntimeException|Exception across 2 contexts';

			foreach ($sorted as $i => $context) {
				$node = $this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteVarOrigin', [new Variable('x')]);
				$scope = $this->scopeForVarOrigin(
					$dir . '/target.latte',
					'latteMain_ctx' . $i,
					$context->getVars()['x'],
				);

				$errors = $rule->processNode($node, $scope);

				self::assertCount(1, $errors);
				self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
				self::assertSame(
					sprintf(
						"\$x: %s\nchain: %s\nprovenance: %s\nunion: %s",
						$context->getVars()['x'],
						implode(' -> ', $context->getChain()),
						$context->getProvenance()['x'],
						$union,
					),
					$errors[0]->getMessage(),
				);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpVarOriginNamesATypeTheContextsShareOnce(): void
	{
		$dir = $this->isolatedDir('var-origin-shared');
		FileSystem::write(
			$dir . '/includer-a.latte',
			"{varType Exception \$x}\n{varType int \$y}\n{include 'target.latte', x => \$x, y => \$y}\n",
		);
		FileSystem::write(
			$dir . '/includer-b.latte',
			"{varType Exception \$x}\n{varType string \$y}\n{include 'target.latte', x => \$x, y => \$y}\n",
		);
		FileSystem::write($dir . '/target.latte', "irrelevant\n");

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$resolver = new ContextResolver(
				$edgeIndex,
				$universe,
				new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
			);
			$rule = new LatteDebugDumpRule(TestGuard::latte(), $resolver, $edgeIndex, $universe);
			self::assertCount(2, $resolver->contextsFor('target.latte'));

			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteVarOrigin', [new Variable('x')]),
				$this->scopeForVarOrigin($dir . '/target.latte', 'latteMain_ctx0', 'Exception'),
			);

			self::assertCount(1, $errors);
			self::assertStringEndsWith("\nunion: Exception across 2 contexts", $errors[0]->getMessage());
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * The bare form {do dumpLatteVarOrigin($x)} matches too.
	 *
	 * @group latte2
	 */
	public function testDumpVarOriginMatchesTheBareUnqualifiedFunctionName(): void
	{
		$dir = $this->isolatedDir('bare-var-origin');
		FileSystem::write($dir . '/target.latte', "irrelevant\n");

		try {
			$node = $this->funcCall('dumpLatteVarOrigin', [new Variable('x')]);
			$scope = $this->scopeForVarOrigin($dir . '/target.latte', 'latteMain_ctx0', 'stdClass');

			$errors = $this->rule($dir)->processNode($node, $scope);

			self::assertCount(1, $errors);
			self::assertSame(
				"\$x: stdClass\nchain: root (no incoming edges)\nprovenance: default:mixed\nunion: mixed across 1 context",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpVarOriginDegradesToUnknownWhenScopeIsNotAContextClone(): void
	{
		$dir = $this->isolatedDir('var-origin-no-clone');
		FileSystem::write($dir . '/target.latte', "irrelevant\n");

		try {
			$node = $this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteVarOrigin', [new Variable('x')]);
			// 'latteMain' (no _ctxN suffix) - a block/prepare scope, never context-cloned; the rule
			// must still emit ONE valid error rather than crash or silently no-op.
			$scope = $this->scopeForVarOrigin($dir . '/target.latte', 'latteMain', 'stdClass');

			$errors = $this->rule($dir)->processNode($node, $scope);

			self::assertCount(1, $errors);
			self::assertSame(
				"\$x: stdClass\nchain: unknown\nprovenance: unknown\nunion: mixed across 1 context",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpVarOriginNonVariableExpressionUsesAGenericLabel(): void
	{
		$dir = $this->isolatedDir('var-origin-non-variable');
		FileSystem::write($dir . '/target.latte', "irrelevant\n");

		try {
			$node = $this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteVarOrigin',
				[new Expr\ConstFetch(new Name('null'))],
			);
			$scope = $this->scopeForVarOrigin($dir . '/target.latte', 'latteMain_ctx0', 'null');

			$errors = $this->rule($dir)->processNode($node, $scope);

			self::assertCount(1, $errors);
			self::assertSame(
				"expr: null\nchain: root (no incoming edges)\nprovenance: unknown\nunion: null across 1 context",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testProcessNodeIgnoresUnrelatedFunctionCalls(): void
	{
		$dir = $this->isolatedDir('unrelated');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('strlen', [new Variable('x')]),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertSame([], $errors);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testProcessNodeIgnoresCallsOutsideLatteScopedFiles(): void
	{
		$dir = $this->isolatedDir('non-latte');

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteIncluders'),
				$this->scopeForFile('/some/where/Regular.php'),
			);

			self::assertSame([], $errors);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpCustomsReportsNoHarvestSourceConfiguredAndNoTemplateWhenNeitherIsWired(): void
	{
		$dir = $this->isolatedDir('customs-none');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteCustoms'),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
			self::assertSame(
				'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)'
				. "\ntemplate: (none)\ntemplate filters: (none)\ntemplate functions: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * The bare form {do dumpLatteCustoms()} matches too.
	 *
	 * @group latte2
	 */
	public function testDumpCustomsMatchesTheBareUnqualifiedFunctionName(): void
	{
		$dir = $this->isolatedDir('bare-customs');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall('dumpLatteCustoms'),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)'
				. "\ntemplate: (none)\ntemplate filters: (none)\ntemplate functions: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A configured engine loader whose harvest comes back empty reports (none) per kind, not the no-source line.
	 *
	 * @group latte2
	 */
	public function testDumpCustomsReportsNoneForEveryGlobalKindWhenTheConfiguredSourceYieldsAnEmptyHarvest(): void
	{
		$dir = $this->isolatedDir('customs-empty-harvest');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$harvester = TestAdapter::harvester(new EngineSource(
				null,
				__DIR__ . '/../Customs/Fixtures/engine-loader-throwing.php',
			));
			$universe = new LatteUniverse([$dir], $dir);
			$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$resolver = new ContextResolver(
				$edgeIndex,
				$universe,
				new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
			);
			$rule = new LatteDebugDumpRule(
				TestGuard::latte(),
				$resolver,
				$edgeIndex,
				$universe,
				$harvester,
			);

			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteCustoms'),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				"global filters: (none)\nglobal functions: (none)\nglobal macros: (none)"
				. "\ntemplate: (none)\ntemplate filters: (none)\ntemplate functions: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpCustomsListsTheFiltersTheLoadersAnswerForTheTemplatesUnderTheirOwnHeading(): void
	{
		$dir = $this->isolatedDir('customs-loader-filters');
		FileSystem::write($dir . '/loaded.latte', "{\$a|dyn}\n{\$a|nope}\n");

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$harvester = TestAdapter::harvester(
				new EngineSource(null, __DIR__ . '/../Customs/Fixtures/engine-loader-filter-loader.php'),
				$universe,
			);
			$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$resolver = new ContextResolver(
				$edgeIndex,
				$universe,
				new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
			);
			$rule = new LatteDebugDumpRule(
				TestGuard::latte(),
				$resolver,
				$edgeIndex,
				$universe,
				$harvester,
			);

			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteCustoms'),
				$this->scopeForFile($dir . '/loaded.latte'),
			);

			self::assertCount(1, $errors);
			self::assertStringContainsString("\nloader filters: dyn\nglobal functions: ", $errors[0]->getMessage());
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testDumpCustomsListsPerTemplateEntriesFromTheCurrentTemplatesTemplateTypeWithTheDeclaringClassNamed(): void
	{
		$dir = $this->isolatedDir('customs-per-template');
		$fqcn = FixtureTemplateTypeCustoms::class;
		FileSystem::write($dir . '/target.latte', "{templateType $fqcn}\nHello.\n");

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$resolver = new ContextResolver(
				$edgeIndex,
				$universe,
				new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
			);
			$rule = new LatteDebugDumpRule(
				TestGuard::latte(),
				$resolver,
				$edgeIndex,
				$universe,
				null,
				$this->templateTypeCustoms(),
			);

			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteCustoms'),
				$this->scopeForFile($dir . '/target.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)'
				. "\ntemplate: $fqcn"
				. "\ntemplate filters: myTplFilter ($fqcn)"
				. "\ntemplate functions: myTplFunction ($fqcn)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsReportsUnknownClassExplicitly(): void
	{
		$dir = $this->isolatedDir('render-facts-unknown');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
			self::assertSame(
				"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno render facts: class not found",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsWithoutReflectionReportsAClassWithNothingReadAsNotFound(): void
	{
		$dir = $this->isolatedDir('render-facts-unknown-unreflected');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir, false)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno render facts: class not found",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** The bare form {do dumpLatteRenderFacts(\X::class)} matches too. */
	public function testDumpRenderFactsMatchesTheBareUnqualifiedFunctionName(): void
	{
		$dir = $this->isolatedDir('bare-render-facts');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'dumpLatteRenderFacts',
					[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno render facts: class not found",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsReportsNonQualifyingClassExplicitly(): void
	{
		$dir = $this->isolatedDir('render-facts-non-qualifying');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(UnrelatedNameOnlyPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . UnrelatedNameOnlyPresenter::class
				. "\nno render facts: class does not qualify"
				. ' (no template surface or trusted createTemplate call under the app root)',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersAssignmentsWithTypeCertaintyAndSites(): void
	{
		$dir = $this->isolatedDir('render-facts-assignments');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(ConditionalCertaintyPresenter::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(ConditionalCertaintyPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . ConditionalCertaintyPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments:"
				. "\n\$definite: 'x' (happens) @ {$file}:19"
				. "\n\$maybe: 'y' (maybe) @ {$file}:22"
				. "\nsetFile targets: (none)"
				. "\nrender sites: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersRegisteredFilters(): void
	{
		$dir = $this->isolatedDir('render-facts-filters');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(DumpedFilterControl::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(DumpedFilterControl::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertStringEndsWith(
				"\nrender sites: (none)"
				. "\nfilters: (open: filter loader @ {$file}:21)"
				. "\nmail: static " . FilterHelpers::class . "::email (happens) @ {$file}:16"
				. "\nshout: stub (maybe) @ {$file}:18"
				. "\nfunctions:"
				. "\nmoney: static " . FilterHelpers::class . "::email (happens) @ {$file}:22",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersWhatEachRenderContextRegistersAssignsAndLeavesOpen(): void
	{
		$dir = $this->isolatedDir('render-facts-contexts');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(DumpedRenderContextControl::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk(
				$dir,
				true,
				(string) realpath(__DIR__ . '/../Bridge/Fixtures/Edges'),
			)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(DumpedRenderContextControl::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			$control = DumpedRenderContextControl::class;
			$email = 'static ' . FilterHelpers::class . '::email';
			$latte = dirname((string) $file) . '/dumped.latte';
			self::assertCount(1, $errors);
			self::assertSame(
				"class: $control"
				. "\ntemplate class: " . DefaultTemplate::class . ' (phpdoc, happens)'
				. "\ntemplate class candidates:"
				. "\n" . DefaultTemplate::class . ' (phpdoc, happens)'
				. "\n" . DefaultTemplate::class . ' (genericBinding, happens)'
				. "\nassignments:"
				. "\n\$footer: 'after' (happens) @ {$file}:34"
				. "\nsetFile targets: (none)"
				. "\nrender sites:"
				. "\n{$file}:31 (file: '$latte')"
				. "\n{$file}:39 (file arg, non-literal)"
				. "\nfilters: (open: unread call @ {$file}:30)"
				. "\nlate: $email (happens) @ {$file}:32"
				. "\nmail: $email (happens) @ {$file}:24"
				. "\nshout: $email (maybe) @ {$file}:27"
				. "\nfunctions: (open: unread call @ {$file}:30)"
				. "\nlateFunction: $email (happens) @ {$file}:33"
				. "\nmoney: $email (happens) @ {$file}:25"
				. "\nrender contexts:"
				. "\n{$control}::render() -> 'Filters/dumped.latte'"
				. "\n  filters: mail, shout (maybe: conditionally in {$control}::render()), late (only after the render)"
				. "\n  functions: money, lateFunction (only after the render)"
				. "\n  variables: \$footer (only after the render)"
				. "\n  open: filter unread call in {$control}::render(), function unread call in {$control}::render(),"
				. " tag unread call in {$control}::render(), variable unread call in {$control}::render()"
				. "\n{$control}::renderFile() -> file unknown",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersSetFileTargetsWithKindAndSite(): void
	{
		$dir = $this->isolatedDir('render-facts-setfile');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(SetFileConventionPresenter::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(SetFileConventionPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . SetFileConventionPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets:"
				. "\nconvention (happens) @ {$file}:16"
				. "\nrender sites: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersRenderSitesWithLiteralPath(): void
	{
		$dir = $this->isolatedDir('render-facts-render-sites');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(RenderSiteLiteralPresenter::class))->getFileName();
		self::assertIsString($file);
		$literal = dirname($file) . '/foo.latte';

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(RenderSiteLiteralPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . RenderSiteLiteralPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets: (none)"
				. "\nrender sites:"
				. "\n{$file}:16 (file: '{$literal}')"
				. "\nrender contexts:"
				. "\n" . RenderSiteLiteralPresenter::class . "::render() -> 'foo.latte'",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersSetFileLiteralTargetWithTheQuotedPath(): void
	{
		$dir = $this->isolatedDir('render-facts-setfile-literal');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(SetFileConditionalPresenter::class))->getFileName();
		self::assertIsString($file);
		$literal = dirname($file) . '/cond.latte';

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(SetFileConditionalPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . SetFileConditionalPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets:"
				. "\nliteral '{$literal}' (maybe) @ {$file}:20"
				. "\nrender sites: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersSetFileOpaqueTargetWithoutAPath(): void
	{
		$dir = $this->isolatedDir('render-facts-setfile-opaque');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(SetFileOpaquePresenter::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(SetFileOpaquePresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . SetFileOpaquePresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets:"
				. "\nopaque (happens) @ {$file}:17"
				. "\nrender sites: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersRenderSiteWithNoFileArg(): void
	{
		$dir = $this->isolatedDir('render-facts-render-no-arg');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(RenderSiteNoArgPresenter::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(RenderSiteNoArgPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . RenderSiteNoArgPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets: (none)"
				. "\nrender sites:"
				. "\n{$file}:16 (no file arg)"
				. "\nrender contexts:"
				. "\n" . RenderSiteNoArgPresenter::class . '::render() -> file unknown',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersRenderSiteWithAFileArgAMethodReturns(): void
	{
		$dir = $this->isolatedDir('render-facts-render-non-literal');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$file = (new ReflectionClass(RenderSiteNonLiteralArgPresenter::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(RenderSiteNonLiteralArgPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . RenderSiteNonLiteralArgPresenter::class
				. "\ntemplate class: " . UiTemplate::class . ' (templateFloor, happens)'
				. "\nassignments: (none)"
				. "\nsetFile targets: (none)"
				. "\nrender sites:"
				. "\n{$file}:16 (file: 'dynamic.latte')"
				. "\nrender contexts:"
				. "\n" . RenderSiteNonLiteralArgPresenter::class . "::render() -> 'dynamic.latte'",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersThePhpdocChannelInTheTemplateClassLine(): void
	{
		$dir = $this->isolatedDir('render-facts-phpdoc-channel');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(TemplateClassPhpdocOverridePresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . TemplateClassPhpdocOverridePresenter::class
				. "\ntemplate class: " . TemplateClassChannelTargetOne::class . ' (phpdoc, maybe)'
				. "\ntemplate class candidates:"
				. "\n" . TemplateClassChannelTargetOne::class . ' (phpdoc, happens)'
				. "\n" . TemplateClassChannelTargetOne::class . ' (genericBinding, happens)'
				. "\n" . TemplateClassChannelTargetTwo::class . ' (createTemplate, happens) @ 22'
				. "\nassignments: (none)"
				. "\nsetFile targets: (none)"
				. "\nrender sites: (none)",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersTheGenericBindingChannelInTheTemplateClassLine(): void
	{
		$dir = $this->isolatedDir('render-facts-generic-binding-channel');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		$file = (new ReflectionClass(GetTemplateOnlySurfaceFixture::class))->getFileName();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(GetTemplateOnlySurfaceFixture::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . GetTemplateOnlySurfaceFixture::class
				. "\ntemplate class: " . DefaultTemplate::class . ' (genericBinding, happens)'
				. "\ntemplate class candidates:"
				. "\n" . DefaultTemplate::class . ' (genericBinding, happens)'
				. "\nassignments:"
				. "\n\$heading: 'from-get-template' (happens) @ {$file}:25"
				. "\n\$subtitle: 'maybe' (maybe) @ {$file}:28"
				. "\nsetFile targets: (none)"
				. "\nrender sites:"
				. "\n{$file}:31 (no file arg)"
				. "\nrender contexts:"
				. "\n" . GetTemplateOnlySurfaceFixture::class . '::render() -> file unknown'
				. "\n  variables: \$heading: 'from-get-template', \$subtitle: 'maybe' (maybe: conditionally in "
				. GetTemplateOnlySurfaceFixture::class . '::render())',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRendersEveryMergedSiteOnOneCandidateLine(): void
	{
		$dir = $this->isolatedDir('render-facts-candidate-sites');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(TemplateClassRepeatedObservationPresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . TemplateClassRepeatedObservationPresenter::class
				. "\ntemplate class: " . TemplateClassChannelTargetThree::class . ' (factoryStatic, maybe)'
				. "\ntemplate class candidates:"
				. "\n" . TemplateClassChannelTargetThree::class . ' (factoryStatic, maybe) @ 16, 19'
				. "\nassignments: (none)"
				. "\nsetFile targets: (none)"
				. "\nrender sites: (none)"
				. "\nrender contexts:"
				. "\naction 'default' of " . TemplateClassRepeatedObservationPresenter::class . ' -> view default',
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** The render-facts dump describes a PHP class, so it fires from any analysed file, a presenter file included. */
	public function testDumpRenderFactsFiresOutsideLatteScopedFiles(): void
	{
		$dir = $this->isolatedDir('render-facts-php-context');

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
				),
				$this->scopeForFile('/some/where/RegularPresenter.php'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno render facts: class not found",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsRequiresAClassConstantArgument(): void
	{
		$dir = $this->isolatedDir('render-facts-bad-arg');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$rule = $this->ruleWithRenderWalk($dir);
			$scope = $this->scopeForFile($dir . '/lonely.latte');

			foreach ([
				[new String_(SamplePresenter::class)],
				[],
			] as $args) {
				$errors = $rule->processNode(
					$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts', $args),
					$scope,
				);

				self::assertCount(1, $errors);
				self::assertSame(
					'dumpLatteRenderFacts() expects a ::class constant argument',
					$errors[0]->getMessage(),
				);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpRenderFactsReportsWalkNotWiredInsteadOfCrashing(): void
	{
		$dir = $this->isolatedDir('render-facts-no-walk');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->rule($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch(SamplePresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . SamplePresenter::class . "\nno render facts: RenderFactsAssembler not wired",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A class reflection knows without a source file is reported as having no analysable file, not as not found. */
	public function testDumpRenderFactsReportsNoAnalyzableFileForAFilelessClass(): void
	{
		$dir = $this->isolatedDir('render-facts-no-file');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");
		$this->defineFilelessProbeClass();

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteRenderFacts',
					[$this->classConstFetch('LatteBridgeFilelessProbe')],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				"class: LatteBridgeFilelessProbe\nno render facts: class has no analyzable file",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpPairingReportsUnknownClassExplicitly(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\DoesNotExist')],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
		self::assertSame(
			"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Pairing\\Fixtures\\App\\DoesNotExist\nno pairing: class not found",
			$errors[0]->getMessage(),
		);
	}

	/** The bare form {do dumpLattePairing(\X::class)} matches too, from a .latte scope. */
	public function testDumpPairingMatchesTheBareUnqualifiedFunctionName(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'dumpLattePairing',
				[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\DoesNotExist')],
			),
			$this->scopeForFile('/some/where/template.latte'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Pairing\\Fixtures\\App\\DoesNotExist\nno pairing: class not found",
			$errors[0]->getMessage(),
		);
	}

	/** A class without a source file has no analysable file, on the pairing surface. */
	public function testDumpPairingReportsNoAnalyzableFileForAFilelessClass(): void
	{
		$this->defineFilelessProbeClass();

		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch('LatteBridgeFilelessProbe')],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			"class: LatteBridgeFilelessProbe\nno pairing: class has no analyzable file",
			$errors[0]->getMessage(),
		);
	}

	/** A non-qualifying class is reported explicitly and never reaches judge(), which throws on such facts. */
	public function testDumpPairingReportsNonQualifyingClassExplicitly(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingNonQualifyingService::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingNonQualifyingService::class
			. "\nno pairing: class does not qualify"
			. ' (no template surface or trusted createTemplate call under the app root)',
			$errors[0]->getMessage(),
		);
	}

	/**
	 * The dump renders the verdict: a convention-only class shows its convention-resolved primary, not the facts
	 * ladder's Template floor.
	 */
	public function testDumpPairingRendersTheConventionResolvedPrimaryNotTheFactsLadderFloor(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingConventionDelegatingControl::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingConventionDelegatingControl::class
			. "\nprimary: " . PairingBaseTemplateReplica::class . ' (convention, happens)'
			. "\ncandidates:"
			. "\n" . PairingBaseTemplateReplica::class . ' (convention, happens) @ 21'
			. "\nsite pairings: (none)"
			. "\nconflicts: (none)"
			. "\nopaques: (none)",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpPairingRendersCandidateAndMergedConflictLinesNamingBothChannels(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingNarrowerDeclarationPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingNarrowerDeclarationPresenter::class
			. "\nprimary: " . PairingBaseTemplateReplica::class . ' (new, happens)'
			. "\ncandidates:"
			. "\n" . PairingChildTemplateReplica::class . ' (phpdoc, happens)'
			. "\n" . PairingChildTemplateReplica::class . ' (genericBinding, happens)'
			. "\n" . PairingBaseTemplateReplica::class . ' (new, happens) @ 13'
			. "\nsite pairings: (none)"
			. "\nconflicts:"
			. "\n" . PairingChildTemplateReplica::class . ' (phpdoc, genericBinding) vs '
			. PairingBaseTemplateReplica::class . ' (new)'
			. "\nopaques: (none)",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpPairingRendersSitePairingLines(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingDualChannelControl::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingDualChannelControl::class
			. "\nprimary: " . PairingBaseTemplateReplica::class . ' (phpdoc, happens)'
			. "\ncandidates:"
			. "\n" . PairingBaseTemplateReplica::class . ' (phpdoc, happens)'
			. "\n" . PairingBaseTemplateReplica::class . ' (genericBinding, happens)'
			. "\n" . PairingUnrelatedTemplateReplica::class . ' (createTemplate, happens) @ 22'
			. "\nsite pairings:"
			. "\n" . PairingUnrelatedTemplateReplica::class . ' (createTemplate) @ 22'
			. "\nconflicts: (none)"
			. "\nopaques: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * The dynamic marker renders verbatim in the primary and candidate slots; the opaque line names only the channel.
	 */
	public function testDumpPairingRendersTheDynamicMarkerAndTheOpaqueSiteLine(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingConventionDynamicControl::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingConventionDynamicControl::class
			. "\nprimary: *dynamic* (convention, happens)"
			. "\ncandidates:"
			. "\n*dynamic* (convention, happens) @ 19"
			. "\nsite pairings: (none)"
			. "\nconflicts: (none)"
			. "\nopaques:"
			. "\nconvention @ 19",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpPairingRendersTheFloorPrimaryWithEverySectionEmpty(): void
	{
		$errors = $this->pairingRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(PairingDefaultsSilentPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . PairingDefaultsSilentPresenter::class
			. "\nprimary: " . UiTemplate::class . ' (templateFloor, happens)'
			. "\ncandidates: (none)"
			. "\nsite pairings: (none)"
			. "\nconflicts: (none)"
			. "\nopaques: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * A site-less opaque channel from cache-loaded facts renders bare, without the site suffix of the no-site sentinel.
	 */
	public function testDumpPairingRendersASitelessOpaqueChannelBare(): void
	{
		$cacheDir = $this->isolatedDir('pairing-vanished-cache');

		try {
			$factoryDefault = new TemplateFactoryDefaultResolver(null);
			$cache = new PhpFactsCache(
				new LatteAnalysisCache($cacheDir),
				$factoryDefault,
				new DiscoveryResolver(null, [], $cacheDir),
				[],
			);
			$vanishedFact = new TemplateClassFact(
				self::VanishedTemplateClass,
				TemplateClassFact::CHANNEL_PHPDOC,
				Certainty::HAPPENS,
				[],
			);
			$cache->remember(
				PairingVanishedCachePresenter::class,
				static fn (): PhpRenderFacts => new PhpRenderFacts([], [], $vanishedFact, [], [], [$vanishedFact]),
			);

			$errors = $this->pairingRule($cache)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
					[$this->classConstFetch(PairingVanishedCachePresenter::class)],
				),
				$this->scopeForFile('/some/where/RegularPresenter.php'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . PairingVanishedCachePresenter::class
				. "\nprimary: " . self::VanishedTemplateClass . ' (phpdoc, happens)'
				. "\ncandidates:"
				. "\n" . self::VanishedTemplateClass . ' (phpdoc, happens)'
				. "\nsite pairings: (none)"
				. "\nconflicts: (none)"
				. "\nopaques:"
				. "\nphpdoc",
				$errors[0]->getMessage(),
			);
		} finally {
			if (is_dir($cacheDir)) {
				FileSystem::delete($cacheDir);
			}
		}
	}

	public function testDumpPairingRequiresAClassConstantArgument(): void
	{
		$rule = $this->pairingRule();
		$scope = $this->scopeForFile('/some/where/RegularPresenter.php');

		foreach ([
			[new String_(SamplePresenter::class)],
			[],
		] as $args) {
			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLattePairing', $args),
				$scope,
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'dumpLattePairing() expects a ::class constant argument',
				$errors[0]->getMessage(),
			);
		}
	}

	public function testDumpPairingReportsWalkNotWiredInsteadOfCrashing(): void
	{
		$errors = $this->rule($this->isolatedDir('pairing-no-walk'))->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
				[$this->classConstFetch(SamplePresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . SamplePresenter::class . "\nno pairing: RenderFactsAssembler not wired",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpPairingReportsJudgeNotWiredInsteadOfCrashing(): void
	{
		$dir = $this->isolatedDir('pairing-no-judge');
		FileSystem::write($dir . '/lonely.latte', "irrelevant\n");

		try {
			$errors = $this->ruleWithRenderWalk($dir)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLattePairing',
					[$this->classConstFetch(SamplePresenter::class)],
				),
				$this->scopeForFile($dir . '/lonely.latte'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . SamplePresenter::class . "\nno pairing: PairingJudge not wired",
				$errors[0]->getMessage(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDumpDiscoveryReportsUnknownClassExplicitly(): void
	{
		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.debugDump', $errors[0]->getIdentifier());
		self::assertSame(
			"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno discovery: class not found",
			$errors[0]->getMessage(),
		);
	}

	/** The bare form {do dumpLatteDiscovery(\X::class)} matches too, from a .latte scope. */
	public function testDumpDiscoveryMatchesTheBareUnqualifiedFunctionName(): void
	{
		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'dumpLatteDiscovery',
				[$this->classConstFetch('Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DoesNotExist')],
			),
			$this->scopeForFile('/some/where/template.latte'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			"class: Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist\nno discovery: class not found",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpDiscoveryReportsNonQualifyingClassExplicitly(): void
	{
		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(UnrelatedNameOnlyPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . UnrelatedNameOnlyPresenter::class
			. "\nno discovery: class does not qualify"
			. ' (no template surface or trusted createTemplate call under the app root)',
			$errors[0]->getMessage(),
		);
	}

	/** A class without a source file has no analysable file, on the discovery surface. */
	public function testDumpDiscoveryReportsNoAnalyzableFileForAFilelessClass(): void
	{
		$this->defineFilelessProbeClass();

		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch('LatteBridgeFilelessProbe')],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			"class: LatteBridgeFilelessProbe\nno discovery: class has no analyzable file",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpDiscoveryRequiresAClassConstantArgument(): void
	{
		$rule = $this->discoveryRule();
		$scope = $this->scopeForFile('/some/where/RegularPresenter.php');

		foreach ([
			[new String_(SamplePresenter::class)],
			[],
		] as $args) {
			$errors = $rule->processNode(
				$this->funcCall('OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery', $args),
				$scope,
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'dumpLatteDiscovery() expects a ::class constant argument',
				$errors[0]->getMessage(),
			);
		}
	}

	public function testDumpDiscoveryReportsWalkNotWiredInsteadOfCrashing(): void
	{
		$errors = $this->rule($this->isolatedDir('discovery-no-walk'))->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(SamplePresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . SamplePresenter::class . "\nno discovery: RenderFactsAssembler not wired",
			$errors[0]->getMessage(),
		);
	}

	/** Qualifying facts without a discovery fact say so instead of rendering empty sections. */
	public function testDumpDiscoveryReportsFactsCarryingNoDiscoveryFact(): void
	{
		$cacheDir = $this->isolatedDir('discovery-factless');

		try {
			$cache = new PhpFactsCache(
				new LatteAnalysisCache($cacheDir),
				new TemplateFactoryDefaultResolver(null),
				new DiscoveryResolver(null, [], $cacheDir),
				[],
			);
			$cache->remember(
				DiscoveryVendorPresenter::class,
				static fn (): PhpRenderFacts => new PhpRenderFacts(
					[],
					[],
					new TemplateClassFact(
						UiTemplate::class,
						TemplateClassFact::CHANNEL_TEMPLATE_FLOOR,
						Certainty::HAPPENS,
						[],
					),
					[],
					[],
				),
			);

			$errors = $this->discoveryRule(self::MappingLoaderFile, $cache)->processNode(
				$this->funcCall(
					'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
					[$this->classConstFetch(DiscoveryVendorPresenter::class)],
				),
				$this->scopeForFile('/some/where/RegularPresenter.php'),
			);

			self::assertCount(1, $errors);
			self::assertSame(
				'class: ' . DiscoveryVendorPresenter::class . "\nno discovery: facts carry no discovery fact",
				$errors[0]->getMessage(),
			);
		} finally {
			if (is_dir($cacheDir)) {
				FileSystem::delete($cacheDir);
			}
		}
	}

	public function testDumpDiscoveryRendersViewsFormulaCandidatesAndTheLayoutWalk(): void
	{
		$file = self::fixtureFile(DiscoveryVendorPresenter::class);

		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DiscoveryVendorPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DiscoveryVendorPresenter::class
			. "\nopen view set: no"
			. "\nviews:"
			. "\ndefault (happens) @ {$file}:10 from actionDefault"
			. "\ndetail (happens) @ {$file}:14 from renderDetail"
			. "\nview candidates:"
			. "\ndefault:"
			. "\nApp/templates/DiscoveryVendor/default.latte (formula, exists, chosen)"
			. "\nApp/templates/DiscoveryVendor.default.latte (formula, missing)"
			. "\ndetail:"
			. "\nApp/templates/DiscoveryVendor/detail.latte (formula, missing)"
			. "\nApp/templates/DiscoveryVendor.detail.latte (formula, missing)"
			. "\nlayout candidates:"
			. "\nApp/templates/DiscoveryVendor/@layout.latte (layout, missing)"
			. "\nApp/templates/DiscoveryVendor.@layout.latte (layout, missing)"
			. "\nApp/templates/@layout.latte (layout, missing)"
			. "\ntemplates/@layout.latte (layout, missing)"
			. "\nopaques: (none)"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * A template file where the formula puts it is a renderable view without an action or render method: in the
	 * candidates, with the views section empty.
	 */
	public function testDumpDiscoveryRendersFileDerivedViewsWithAnEmptyViewsSection(): void
	{
		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DiscoveryMethodlessPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DiscoveryMethodlessPresenter::class
			. "\nopen view set: no"
			. "\nviews: (none)"
			. "\nview candidates:"
			. "\nadd:"
			. "\nApp/templates/DiscoveryMethodless/add.latte (formula, exists, chosen)"
			. "\nApp/templates/DiscoveryMethodless.add.latte (formula, missing)"
			. "\nlayout candidates:"
			. "\nApp/templates/DiscoveryMethodless/@layout.latte (layout, missing)"
			. "\nApp/templates/DiscoveryMethodless.@layout.latte (layout, missing)"
			. "\nApp/templates/@layout.latte (layout, missing)"
			. "\ntemplates/@layout.latte (layout, missing)"
			. "\nopaques: (none)"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * A proven setFile wins its view, chosen even when the file is missing, and suppresses the formula for that view
	 * only.
	 */
	public function testDumpDiscoveryRendersASetFileWinnerBesideAnUnsuppressedFormulaView(): void
	{
		$file = self::fixtureFile(DiscoverySetFileActionPresenter::class);

		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DiscoverySetFileActionPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DiscoverySetFileActionPresenter::class
			. "\nopen view set: no"
			. "\nviews:"
			. "\nbar (happens) @ {$file}:15 from actionBar"
			. "\nfoo (happens) @ {$file}:10 from actionFoo"
			. "\nview candidates:"
			. "\nbar:"
			. "\nApp/templates/DiscoverySetFileAction/bar.latte (formula, missing)"
			. "\nApp/templates/DiscoverySetFileAction.bar.latte (formula, missing)"
			. "\nfoo:"
			. "\nApp/custom-foo.latte (setFile, missing, chosen)"
			. "\nlayout candidates:"
			. "\nApp/templates/DiscoverySetFileAction/@layout.latte (layout, missing)"
			. "\nApp/templates/DiscoverySetFileAction.@layout.latte (layout, missing)"
			. "\nApp/templates/@layout.latte (layout, missing)"
			. "\ntemplates/@layout.latte (layout, missing)"
			. "\nopaques: (none)"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * A non-derivable setFile argument gives an opaque entry with its site line and a view with an empty candidate
	 * list.
	 */
	public function testDumpDiscoveryRendersASiteLineOpaqueAndAnEmptyCandidateList(): void
	{
		$file = self::fixtureFile(DiscoverySetFileOpaquePresenter::class);

		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DiscoverySetFileOpaquePresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DiscoverySetFileOpaquePresenter::class
			. "\nopen view set: no"
			. "\nviews:"
			. "\ndefault (happens) @ {$file}:10 from actionDefault"
			. "\nview candidates:"
			. "\ndefault: (none)"
			. "\nlayout candidates:"
			. "\nApp/templates/DiscoverySetFileOpaque/@layout.latte (layout, missing)"
			. "\nApp/templates/DiscoverySetFileOpaque.@layout.latte (layout, missing)"
			. "\nApp/templates/@layout.latte (layout, missing)"
			. "\ntemplates/@layout.latte (layout, missing)"
			. "\nopaques:"
			. "\nsetFile argument is not statically resolvable @ 13"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * A control's convention candidate lands in the viewless bucket, and the presenter-only layout channel stays empty.
	 */
	public function testDumpDiscoveryRendersTheViewlessBucketForAControlConvention(): void
	{
		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DiscoveryTemplatesPathControl::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DiscoveryTemplatesPathControl::class
			. "\nopen view set: no"
			. "\nviews: (none)"
			. "\nview candidates:"
			. "\n(no view):"
			. "\nApp/templates/discoveryTemplatesPathControl.latte (convention, missing, chosen)"
			. "\nlayout candidates: (none)"
			. "\nopaques: (none)"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/** A dynamic setView argument opens the view set, which no other check diagnoses. */
	public function testDumpDiscoveryMarksAnOpenViewSet(): void
	{
		$file = self::fixtureFile(DynamicViewPresenter::class);

		$errors = $this->discoveryRule()->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(DynamicViewPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . DynamicViewPresenter::class
			. "\nopen view set: yes"
			. "\nviews:"
			. "\ndefault (happens) @ {$file}:10 from actionDefault"
			. "\nview candidates:"
			. "\ndefault:"
			. "\nApp/templates/DynamicView/default.latte (formula, missing)"
			. "\nApp/templates/DynamicView.default.latte (formula, missing)"
			. "\nlayout candidates:"
			. "\nApp/templates/DynamicView/@layout.latte (layout, missing)"
			. "\nApp/templates/DynamicView.@layout.latte (layout, missing)"
			. "\nApp/templates/@layout.latte (layout, missing)"
			. "\ntemplates/@layout.latte (layout, missing)"
			. "\nopaques: (none)"
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * Mutation-derived views name the writing call; without a presenter mapping the name never reverse-maps, a
	 * site-less opaque entry.
	 */
	public function testDumpDiscoveryRendersMutationDerivedViewsAndASiteLessOpaque(): void
	{
		$file = self::fixtureFile(OverwriteOrderViewPresenter::class);

		$errors = $this->discoveryRule(null)->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(OverwriteOrderViewPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . OverwriteOrderViewPresenter::class
			. "\nopen view set: no"
			. "\nviews:"
			. "\ndefault (happens) @ {$file}:10 from actionDefault"
			. "\nfinal (maybe) @ {$file}:19 from setView:19"
			. "\nswitched (maybe) @ {$file}:13 from changeAction:13"
			. "\nview candidates:"
			. "\ndefault: (none)"
			. "\nfinal: (none)"
			. "\nswitched: (none)"
			. "\nlayout candidates: (none)"
			. "\nopaques:"
			. "\npresenter name unresolved: no mapping reverse-maps class " . OverwriteOrderViewPresenter::class
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * nette/application 3.2's switch() writes a view from an action and from a render method; the conditional write
	 * renders as maybe.
	 */
	public function testDumpDiscoveryRendersASwitchAsAViewMutation(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '^3.2');
		$file = self::fixtureFile(SwitchViewsPresenter::class);

		$errors = $this->discoveryRule(null)->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(SwitchViewsPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertStringContainsString(
			"\nviews:"
			. "\ndefault (happens) @ {$file}:10 from actionDefault"
			. "\nfourth (happens) @ {$file}:21 from switch:21"
			. "\nother (happens) @ {$file}:15, {$file}:12 from actionOther, switch:12"
			. "\nthird (happens) @ {$file}:19 from renderThird"
			. "\nview candidates:",
			$errors[0]->getMessage(),
		);
	}

	public function testDumpDiscoveryRendersOnlyTheWrittenViewEveryPathSends(): void
	{
		$file = self::fixtureFile(LifecycleViewsPresenter::class);

		$errors = $this->discoveryRule(null)->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(LifecycleViewsPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . LifecycleViewsPresenter::class
			. "\nopen view set: no"
			. "\nviews:"
			. "\nafterR (happens) @ {$file}:44 from setView:44"
			. "\ndefault (happens) @ {$file}:22 from actionDefault"
			. "\ndetail (happens) @ {$file}:33 from renderDetail"
			. "\nother (happens) @ {$file}:26 from actionOther"
			. "\nview candidates:"
			. "\nafterR: (none)"
			. "\ndefault: (none)"
			. "\ndetail: (none)"
			. "\nother: (none)"
			. "\nlayout candidates: (none)"
			. "\nopaques:"
			. "\npresenter name unresolved: no mapping reverse-maps class " . LifecycleViewsPresenter::class
			. "\nineffective mutations: (none)",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * Writes too late to take effect are recorded as mutations, kept out of the view set and listed with their
	 * lifecycle phase.
	 */
	public function testDumpDiscoveryListsIneffectiveMutationsWithTheirPhase(): void
	{
		$errors = $this->discoveryRule(null)->processNode(
			$this->funcCall(
				'OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery',
				[$this->classConstFetch(ShutdownOnlyViewPresenter::class)],
			),
			$this->scopeForFile('/some/where/RegularPresenter.php'),
		);

		self::assertCount(1, $errors);
		self::assertSame(
			'class: ' . ShutdownOnlyViewPresenter::class
			. "\nopen view set: no"
			. "\nviews: (none)"
			. "\nview candidates: (none)"
			. "\nlayout candidates: (none)"
			. "\nopaques:"
			. "\npresenter name unresolved: no mapping reverse-maps class " . ShutdownOnlyViewPresenter::class
			. "\nineffective mutations:"
			. "\nsetView (shutdown) @ 13"
			. "\nchangeAction (shutdown) @ 19",
			$errors[0]->getMessage(),
		);
	}

	/**
	 * Defines a class reflection resolves through the runtime fallback without a file; every built-in has a stub path.
	 */
	private function defineFilelessProbeClass(): void
	{
		if (!class_exists('LatteBridgeFilelessProbe', false)) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged
			eval('class LatteBridgeFilelessProbe {}');
		}
	}

	private function templateTypeCustoms(): TemplateTypeCustoms
	{
		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionSimpleParser');

		return new TemplateTypeCustoms(new PhpVersion(70400), $parser, TestAdapter::factoryFor('2.11.7.0'));
	}

	private function rule(string $dir): LatteDebugDumpRule
	{
		$universe = new LatteUniverse([$dir], $dir);
		$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$resolver = new ContextResolver(
			$edgeIndex,
			$universe,
			new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
		);

		return new LatteDebugDumpRule(TestGuard::latte(), $resolver, $edgeIndex, $universe);
	}

	private function ruleWithRenderWalk(
		string $dir,
		bool $reflection = true,
		?string $appRoot = null
	): LatteDebugDumpRule
	{
		$universe = new LatteUniverse([$dir], $dir);
		$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$resolver = new ContextResolver(
			$edgeIndex,
			$universe,
			new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
		);

		return new LatteDebugDumpRule(
			TestGuard::latte(),
			$resolver,
			$edgeIndex,
			$universe,
			null,
			null,
			$this->renderWalk($appRoot),
			null,
			null,
			$reflection ? PHPStanTestCase::createReflectionProvider() : null,
		);
	}

	private function pairingRule(?PhpFactsCache $renderFactsCache = null): LatteDebugDumpRule
	{
		$dir = $this->isolatedDir('pairing');
		$universe = new LatteUniverse([$dir], $dir);
		$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$resolver = new ContextResolver(
			$edgeIndex,
			$universe,
			new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
		);
		$reflectionProvider = PHPStanTestCase::createReflectionProvider();
		$appRoot = realpath(__DIR__ . '/../Bridge/Pairing/Fixtures/App');
		self::assertNotFalse($appRoot);

		return new LatteDebugDumpRule(
			TestGuard::latte(),
			$resolver,
			$edgeIndex,
			$universe,
			null,
			null,
			$this->renderWalk($appRoot),
			$renderFactsCache,
			new PairingJudge($reflectionProvider),
			$reflectionProvider,
		);
	}

	private function discoveryRule(
		?string $mappingLoaderFile = self::MappingLoaderFile,
		?PhpFactsCache $renderFactsCache = null
	): LatteDebugDumpRule
	{
		$dir = $this->isolatedDir('discovery');
		$universe = new LatteUniverse([$dir], $dir);
		$edgeIndex = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$resolver = new ContextResolver(
			$edgeIndex,
			$universe,
			new CapturedOverlay(new SiteScopeStore($dir . '/__absent_store__'), true),
		);
		$appRoot = realpath(__DIR__ . '/../Bridge/Fixtures/App');
		self::assertNotFalse($appRoot);
		$fixturesRoot = realpath(__DIR__ . '/../Bridge/Fixtures');
		self::assertNotFalse($fixturesRoot);
		$reflectionProvider = PHPStanTestCase::createReflectionProvider();

		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionRichParser');

		return new LatteDebugDumpRule(
			TestGuard::latte(),
			$resolver,
			$edgeIndex,
			$universe,
			null,
			null,
			new RenderFactsAssembler(
				$reflectionProvider,
				new MethodSummaries($parser),
				[$appRoot],
				new TemplateFactoryDefaultResolver(null),
				new DiscoveryResolver($mappingLoaderFile, self::DiscoveryFormulas, $fixturesRoot),
				ScopeValueTypers::create(PHPStanTestCase::getContainer()),
			),
			$renderFactsCache,
			null,
			$reflectionProvider,
		);
	}

	/**
	 * @param class-string $className
	 */
	private static function fixtureFile(string $className): string
	{
		$file = (new ReflectionClass($className))->getFileName();
		self::assertIsString($file);

		return $file;
	}

	private function renderWalk(?string $appRoot = null): RenderFactsAssembler
	{
		if ($appRoot === null) {
			$appRoot = realpath(__DIR__ . '/../Bridge/Fixtures/App');
			self::assertNotFalse($appRoot);
		}

		/** @var Parser $parser */
		$parser = PHPStanTestCase::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			PHPStanTestCase::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], $appRoot),
			ScopeValueTypers::create(PHPStanTestCase::getContainer()),
		);
	}

	private function classConstFetch(string $className): ClassConstFetch
	{
		return new ClassConstFetch(new FullyQualified($className), new Identifier('class'));
	}

	/**
	 * @param list<Expr> $argExprs
	 */
	private function funcCall(string $functionName, array $argExprs = []): FuncCall
	{
		$args = [];
		foreach ($argExprs as $expr) {
			$args[] = new Arg($expr);
		}

		return new FuncCall(new Name($functionName), $args, ['startLine' => 1]);
	}

	/**
	 * A bare Scope stub: the rule calls only Scope methods, although its interface types the parameter as the full
	 * intersection.
	 *
	 * @return Scope&CollectedDataEmitter&NodeCallbackInvoker&DependencyTracker
	 */
	private function scopeForFile(string $file): Scope
	{
		/** @var TrackingScope&Stub $scope */
		$scope = $this->createStub(TrackingScope::class);
		$scope->method('getFile')->willReturn($file);

		return $scope;
	}

	/**
	 * @return Scope&CollectedDataEmitter&NodeCallbackInvoker&DependencyTracker
	 */
	private function scopeForVarOrigin(string $file, string $functionName, string $typeDescription): Scope
	{
		/** @var TrackingScope&Stub $scope */
		$scope = $this->createStub(TrackingScope::class);
		$scope->method('getFile')->willReturn($file);
		$scope->method('getFunctionName')->willReturn($functionName);
		$scope->method('getType')->willReturn($this->describedType($typeDescription));

		return $scope;
	}

	private function describedType(string $description): Type
	{
		$type = $this->createStub(Type::class);
		$type->method('describe')->willReturn($description);

		return $type;
	}

	private function isolatedDir(string $prefix): string
	{
		return TempDirectory::path('latte-debug-dump-rule-' . $prefix);
	}

}
