<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use OriPhpstan\Nette\Latte\Rule\LatteDiscoveryRule;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryDynamicReturnControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnassignedPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnmappedAbstractRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnmappedEndpoint;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureLegacyPathControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixturePresenterTemplateLocator;
use function is_dir;
use function realpath;

/**
 * @extends RuleTestCase<LatteDiscoveryRule>
 */
final class LatteDiscoveryRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FixtureDir = __DIR__ . '/../Bridge/Fixtures/App';

	private const LegacyPathsDir = __DIR__ . '/../Bridge/Fixtures/LegacyPaths';

	private const EdgesDir = __DIR__ . '/../Bridge/Fixtures/Edges';

	private const MappingLoaderFile = __DIR__ . '/../Bridge/Fixtures/presenter-mapping-container-loader.php';

	private const EdgesMappingLoaderFile = __DIR__ . '/../Bridge/Fixtures/edges-mapping-container-loader.php';

	private const AssignedFormulas = [
		FixtureLegacyPathControlBase::class => 'dirname-lcfirst',
		FixturePresenterTemplateLocator::class => 'samedir-single',
	];

	private ?string $cacheDir = null;

	private ?string $guardLoader = self::MappingLoaderFile;

	/** @var list<string> */
	private array $appDirs = [self::FixtureDir];

	private string $mappingLoader = self::MappingLoaderFile;

	protected function tearDown(): void
	{
		parent::tearDown();

		if ($this->cacheDir !== null && is_dir($this->cacheDir)) {
			FileSystem::delete($this->cacheDir);
		}

		$this->cacheDir = null;
	}

	protected function getRule(): Rule
	{
		$appRoots = [];
		foreach ($this->appDirs as $appDir) {
			$appRoot = realpath($appDir);
			self::assertNotFalse($appRoot);
			$appRoots[] = $appRoot;
		}

		$projectRoot = realpath(__DIR__ . '/../Bridge/Fixtures');
		self::assertNotFalse($projectRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$factoryDefault = new TemplateFactoryDefaultResolver(null);
		$discoveryResolver = new DiscoveryResolver(
			$this->mappingLoader,
			self::AssignedFormulas,
			$projectRoot,
			null,
			null,
			null,
			new PresenterNamesFactory(self::createReflectionProvider()),
		);

		return new LatteDiscoveryRule(
			TestGuard::latte(true, false, true, $this->guardLoader),
			new RenderFactsAssembler(
				self::createReflectionProvider(),
				new MethodSummaries($parser),
				$appRoots,
				$factoryDefault,
				$discoveryResolver,
				ScopeValueTypers::create(self::getContainer()),
			),
			new PhpFactsCache(
				new LatteAnalysisCache($this->isolatedCacheDir()),
				$factoryDefault,
				$discoveryResolver,
				[],
			),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon', __DIR__ . '/render-facts-value.neon'];
	}

	public function testDynamicSetFileArgumentIsReportedAtTheCallSite(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoverySetFileOpaquePresenter.php'],
			[
				[
					'Template file discovery is opaque.',
					13,
					'setFile argument is not statically resolvable.',
				],
			],
		);
	}

	/** An abstract base's own dynamic setFile site is a renderable contribution, so its hole stays reported. */
	public function testOwnFileSetFileSiteOfAnAbstractControlBaseKeepsItsCallLine(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryInheritedOpaqueBase.php'],
			[
				[
					'Template file discovery is opaque.',
					13,
					'setFile argument is not statically resolvable.',
				],
			],
		);
	}

	/**
	 * A descendant's facts carry the base's site line, so the finding anchors at the descendant's class declaration.
	 */
	public function testInheritedSetFileSiteAnchorsAtTheDescendantClassDeclaration(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryInheritedOpaqueControl.php'],
			[
				[
					'Template file discovery is opaque.',
					5,
					'setFile argument is not statically resolvable.',
				],
			],
		);
	}

	/** Every concrete subclass implements the abstract convention method, so the hole is each subclass's to report. */
	public function testAbstractConventionMethodOfAnAbstractBaseIsNotReported(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryStaticReturnBase.php'], []);
	}

	public function testStaticReturnConventionMethodIsNotReported(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryStaticReturnControl.php'], []);
	}

	public function testDynamicReturnConventionMethodIsReportedAtTheClassDeclaration(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryDynamicReturnControl.php'],
			[
				[
					'Template file discovery is opaque.',
					5,
					'convention method getFormTemplateFile declared by '
					. DiscoveryDynamicReturnControl::class . ' has no assigned discovery formula.',
				],
			],
		);
	}

	public function testUnassignedLocatorOverrideIsReportedAtTheClassDeclaration(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryUnassignedPresenter.php'],
			[
				[
					'Template file discovery is opaque.',
					7,
					'formatTemplateFiles override declared by '
					. DiscoveryUnassignedPresenter::class . ' has no assigned discovery formula.',
				],
			],
		);
	}

	/** A presenter name that does not reverse-map makes the view set opaque, reported at the class declaration. */
	public function testUnresolvedPresenterNameIsReportedAtTheClassDeclaration(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryUnmappedEndpoint.php'],
			[
				[
					'Template file discovery is opaque.',
					9,
					'the presenter factory maps no known name to class '
					. DiscoveryUnmappedEndpoint::class . '.',
				],
			],
		);
	}

	/**
	 * Without templateFactoryContainerLoader every presenter reads as unmapped, so that reason is silent while the
	 * cached fact keeps the opaque.
	 */
	public function testWithoutAMappingSourceTheUnmappedPresenterOpaqueIsNotReported(): void
	{
		$this->guardLoader = null;
		$this->mappingLoader = __DIR__ . '/../Bridge/Fixtures/no-such-loader.php';

		$this->analyse([self::FixtureDir . '/DiscoveryUnmappedEndpoint.php'], []);

		$appRoot = realpath(self::FixtureDir);
		self::assertNotFalse($appRoot);
		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		$discovery = (new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, self::AssignedFormulas, $appRoot),
			ScopeValueTypers::create(self::getContainer()),
		))->factsFor(DiscoveryUnmappedEndpoint::class)->getDiscovery();
		self::assertNotNull($discovery);
		self::assertSame(
			[
				[
					'reason' => DiscoveryResolver::UNKNOWN_FACTORY_REASON . DiscoveryUnmappedEndpoint::class,
					'line' => null,
				],
			],
			$discovery->getOpaques(),
		);
	}

	/** An abstract class's discovery hole is reported only when it contributes a renderable site of its own. */
	public function testAbstractClassWithNothingRenderableOfItsOwnIsSilent(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryUnmappedAbstractEndpoint.php'], []);
	}

	public function testAbstractClassDeclaringItsOwnRenderHookStillReportsItsHole(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryUnmappedAbstractRenderer.php'],
			[
				[
					'Template file discovery is opaque.',
					9,
					'the presenter factory maps no known name to class '
					. DiscoveryUnmappedAbstractRenderer::class . '.',
				],
			],
		);
	}

	public function testMutationsReachableOnlyFromShutdownAreReportedAtTheirCallLines(): void
	{
		$this->analyse(
			[self::FixtureDir . '/ShutdownOnlyViewPresenter.php'],
			[
				[
					'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\ShutdownOnlyViewPresenter::default (tried: App/templates/ShutdownOnlyView/default.latte, App/templates/ShutdownOnlyView.default.latte).',
					8,
				],
				[
					'Call to setView() has no effect at this point of the presenter lifecycle.',
					13,
					'The template file of the view is chosen before shutdown() runs.',
				],
				[
					'Call to changeAction() has no effect at this point of the presenter lifecycle.',
					19,
					'The template file of the view is chosen before shutdown() runs.',
				],
			],
		);
	}

	/** The request sets the action and the view after the constructor and the inject methods. */
	public function testMutationsInTheConstructorAndInjectMethodsAreReportedAsNoOps(): void
	{
		$this->analyse(
			[self::FixtureDir . '/ConstructorViewPresenter.php'],
			[
				[
					'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\ConstructorViewPresenter (tried: App/constructor-view.latte).',
					11,
				],
				[
					'Call to setView() has no effect at this point of the presenter lifecycle.',
					17,
					'The request sets the action and the view after the constructor and the inject methods run.',
				],
				[
					'Call to changeAction() has no effect at this point of the presenter lifecycle.',
					22,
					'The request sets the action and the view after the constructor and the inject methods run.',
				],
			],
		);
	}

	/**
	 * A written view exists when its template file does, a written action when it has an action or render method or a
	 * template file.
	 */
	public function testWrittenViewsAndActionsThatDoNotExistAreReported(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryMissingWritesPresenter.php'], [
			[
				"Call to setView() names view 'ghost', which has no template file.",
				15,
				'Tried: App/templates/DiscoveryMissingWrites/ghost.latte, App/templates/DiscoveryMissingWrites.ghost.latte.',
			],
			[
				"Call to changeAction() names action 'phantom', which has no action or render method and no template file.",
				24,
				'Tried: App/templates/DiscoveryMissingWrites/phantom.latte, App/templates/DiscoveryMissingWrites.phantom.latte.',
			],
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DiscoveryMissingWritesPresenter::methodOnly (tried: App/templates/DiscoveryMissingWrites/methodOnly.latte, App/templates/DiscoveryMissingWrites.methodOnly.latte).',
				34,
			],
		]);
	}

	/**
	 * A template set up only on paths that redirect or send another response is never used; a response that may be the
	 * template makes it possible.
	 */
	public function testATemplateSetUpOnlyOnPathsSendingNoTemplateIsReported(): void
	{
		$this->analyse([self::FixtureDir . '/UnsentSetupPresenter.php'], [
			[
				'Template variable $exported is assigned on paths that send no template.',
				26,
				"Every path of action 'export' running it redirects or sends another response.",
			],
			[
				'Call to setFile() sets a file on paths that send no template.',
				27,
				"Every path of action 'export' running it redirects or sends another response.",
			],
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\UnsentSetupPresenter::leave (tried: App/templates/UnsentSetup/leave.latte, App/templates/UnsentSetup.leave.latte).',
				38,
			],
			[
				'Template variable $leaving is assigned on paths that send no template.',
				41,
				"Every path of action 'leave' running it redirects or sends another response.",
			],
			[
				'Template variable $other might be assigned on paths that send no template.',
				56,
				"Every path of action 'other' running it redirects or sends a response, which may not be this template.",
			],
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\UnsentSetupPresenter::shown (tried: App/templates/UnsentSetup/shown.latte, App/templates/UnsentSetup.shown.latte).',
				60,
			],
			[
				'Template variable $prepared is assigned on paths that send no template.',
				80,
				"Every path of actions 'csv', 'export' running it redirects or sends another response.",
			],
		]);
	}

	/** A setup of an inherited hook is reported in the file declaring it; a presenter without actions runs none named. */
	public function testAnInheritedSetupOfAPresenterWithoutActionsIsReportedInItsOwnFile(): void
	{
		$this->appDirs = [self::EdgesDir];
		$this->mappingLoader = self::EdgesMappingLoaderFile;
		$this->guardLoader = self::EdgesMappingLoaderFile;
		$this->analyse([self::EdgesDir . '/UnsentStartupChildPresenter.php'], []);
		$this->analyse([self::EdgesDir . '/UnsentStartupBasePresenter.php'], [
			[
				'Template variable $leaving is assigned on paths that send no template.',
				17,
				'Every path of an action nothing names running it redirects or sends another response.',
			],
		]);
	}

	public function testOpaqueErrorsCarryTheIgnorableFileDiscoveryOpaqueIdentifier(): void
	{
		$errors = $this->gatherAnalyserErrors([self::FixtureDir . '/DiscoverySetFileOpaquePresenter.php']);

		self::assertCount(1, $errors);
		self::assertSame(LatteDiscoveryRule::OPAQUE_IDENTIFIER, $errors[0]->getIdentifier());
		self::assertTrue($errors[0]->canBeIgnored(), 'discovery opaques must stay baselineable');
	}

	public function testIneffectiveMutationErrorsCarryTheIgnorableMutationIdentifier(): void
	{
		$errors = $this->gatherAnalyserErrors([self::FixtureDir . '/ShutdownOnlyViewPresenter.php']);

		self::assertCount(3, $errors);
		self::assertSame(LatteDiscoveryRule::MUTATION_IDENTIFIER, $errors[1]->getIdentifier());
		self::assertTrue($errors[1]->canBeIgnored(), 'ineffective mutations must stay baselineable');
	}

	/**
	 * setFile has no too-late window in a full render, so a shutdown-phase setFile is effective; files set for every
	 * view are reported missing once, on the class.
	 */
	public function testEffectiveMutationsIncludingAShutdownSetFileAreNoIneffectiveMutation(): void
	{
		$this->analyse([self::FixtureDir . '/SetFilePhasePresenter.php'], [
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\SetFilePhasePresenter::default (tried: App/phase-before.latte, App/phase-shutdown.latte).',
				8,
			],
		]);
	}

	/**
	 * A possibly effective mutation never gets an ineffective-mutation diagnostic; a view it writes without a template
	 * file is reported.
	 */
	public function testMaybeEffectiveMutationsProduceNoDiagnostic(): void
	{
		$this->analyse([self::FixtureDir . '/TwoPhaseHelperViewPresenter.php'], [
			[
				"Call to setView() names view 'contested', which has no template file.",
				23,
				'Tried: App/templates/TwoPhaseHelperView/contested.latte, App/templates/TwoPhaseHelperView.contested.latte.',
			],
		]);
	}

	/** A resolved formula is no opaque; the view whose every candidate is missing is reported on its render method. */
	public function testAViewWhoseCandidatesAllFailExistenceIsReportedOnItsMethod(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryVendorPresenter.php'], [
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DiscoveryVendorPresenter::detail (tried: App/templates/DiscoveryVendor/detail.latte, App/templates/DiscoveryVendor.detail.latte).',
				14,
			],
		]);
	}

	/** A renderer none of whose templates exists is reported as any other. */
	public function testARendererWithoutAnyTemplateIsReportedMissing(): void
	{
		$this->analyse([self::FixtureDir . '/SubModule/DiscoveryDeepPresenter.php'], [
			[
				'No template file found for Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\SubModule\\DiscoveryDeepPresenter::detail (tried: App/templates/DiscoveryDeep/detail.latte, App/templates/DiscoveryDeep.detail.latte).',
				10,
			],
		]);
	}

	/** Nothing outside calls a protected method; the class declaring it is reported, a descendant not calling it is not. */
	public function testARenderEnteredByAnInheritedNonPublicMethodIsNeverReportedMissing(): void
	{
		$this->appDirs = [self::FixtureDir, self::LegacyPathsDir];
		$this->analyse([self::LegacyPathsDir . '/DiscoveryLegacyUnrenderedControl.php'], []);
		$errors = $this->gatherAnalyserErrors([self::LegacyPathsDir . '/DiscoveryLegacyProtectedRenderControl.php']);

		self::assertCount(1, $errors);
		self::assertSame(TemplateTypeChecker::MISSING_IDENTIFIER, $errors[0]->getIdentifier());
		self::assertSame(7, $errors[0]->getLine());
	}

	public function testAnActionRespondingOnEveryPathIsNeverReportedMissing(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryRespondingActionPresenter.php'], []);
	}

	public function testARenderMethodRedirectingOnEveryPathIsNeverReportedMissing(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryRedirectingRenderPresenter.php'], []);
	}

	public function testAnAbstractRendererIsNeverReportedMissing(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryAbstractViewPresenter.php'], []);
	}

	public function testAnOpenViewSetIsNeverReportedMissing(): void
	{
		foreach ($this->gatherAnalyserErrors([self::FixtureDir . '/DynamicViewPresenter.php']) as $error) {
			self::assertNotSame(TemplateTypeChecker::MISSING_IDENTIFIER, $error->getIdentifier());
		}
	}

	public function testAssignedAppLocatorFormulaIsSilent(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryLocatorPresenter.php'], []);
	}

	public function testNonQualifyingClassProducesNothing(): void
	{
		$this->analyse([self::FixtureDir . '/UnrelatedServiceFixture.php'], []);
	}

	private function isolatedCacheDir(): string
	{
		return $this->cacheDir ??= TempDirectory::path('latte-discovery-rule');
	}

}
