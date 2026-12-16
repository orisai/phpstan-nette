<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Closure;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\AbstractActionlessHooksPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\BoundaryChildPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\BoundaryMiddleFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\BranchFilesPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ChangeActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConcreteActionlessHooksPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConditionalAfterUnconditionalPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConditionalCertaintyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConstructorViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentDisagreeingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentExplicitThisControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentForeignControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentForeignReceiverControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentNoneChainLeaf;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentOverrideFactoryControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentSelfChainLeaf;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlArgumentStandaloneFactory;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ControlSetFilePhaseFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CycleHelperTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CycleTerminationPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DeadOverrideControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DynamicViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EnclosingFunctionControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FormCallbackViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\GenericBaseControlDescendantFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\GenericBindingBareExtendsFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\GenericBindingUnresolvableArgFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\GetTemplateOnlySurfaceFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\HelperConditionalityPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\HelperFollowingPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\HelperSetterTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LegacyBaseControlDescendantFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LexicalCallEntryPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LexicalScopeBaseFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LexicalScopeEntryPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LexicalScopeMiddleFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LexicalTraitTargetTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LifecycleViewsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LiteralAssignmentPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LiteralAssignmentTarget;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedMailerLocator;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedNotifier;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LoopBodyCertaintyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\MailerLikeFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Menu\PlainMenuControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Menu\ProjectMenuControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\MethodReturnRhsEntity;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\MethodReturnRhsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\NamespacedBaseControlDescendantFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\NonTemplateIshGetTemplateFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\NonTemplateIshOwnCreateTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\NonTemplateIshOwnGetTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineClosureControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OverwriteOrderViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ParentCreateTemplateConventionFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\PlainVendorControlFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionNeverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\PropertyRhsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\PropertyRhsSource;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\PublicShutdownHelperViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ReassignmentPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteLiteralPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteNoArgPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteNonLiteralArgPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\RenderSiteUnrelatedReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SamplePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileConditionalPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileConventionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileOpaquePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFilePhasePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileProvenancedLocalPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SetFileReceiverFilterPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ShutdownOnlyViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassAgreementFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetFour;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetOne;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetThree;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassChannelTargetTwo;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassConditionalCreateTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassConflictFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassCreateTemplateArgPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassFactoryStaticPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassMultiCandidatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassNewChannelPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassPhpdocOverridePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassPhpdocUnionTypePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateClassRepeatedObservationPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateFactoryProvenanceReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TemplateIshBuilderReceiverFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TrustedStaticCreateTemplateReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\TwoPhaseHelperViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnionAcrossBranchesPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnreachableFilePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedAncestorFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedCreateTemplateReceiverAncestorFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedCreateTemplateReceiverFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedGetTemplateReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedNameOnlyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedProvenanceReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedServiceFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedStaticCreateTemplateReceiverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnresolvableRhsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\VendorSurfaceDescendantFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\WiringPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\DiamondLeftTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\DiamondRightTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\DiamondSharedTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\DiamondTraitControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\ConventionHelper;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\HelperConventionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\InheritedConventionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\LowercaseDispatchPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureFactoryDefaultTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineEngineRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineFactoryControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineParametersControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLinePathControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLinePromoted;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\OneLineBodies\OneLineWiringPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\BoundaryOutsideFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\GenericBaseControlReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\LegacyBaseControlReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\NamespacedBaseControlReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideConventionPresenter;
use function array_column;
use function array_keys;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function basename;
use function dirname;
use function explode;
use function implode;
use function ksort;
use function realpath;
use function sort;
use const SORT_REGULAR;

final class RenderFactsAssemblerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FactoryDefaultContainerLoaderFile = __DIR__ . '/Fixtures/factory-default-container-loader.php';

	private const FactoryDefaultContainerLoaderNoFactoryFile = __DIR__ . '/Fixtures/factory-default-container-loader-no-factory.php';

	private function recognizer(): TemplateRecognizer
	{
		$appRoot = realpath(__DIR__ . '/Fixtures/App');
		self::assertNotFalse($appRoot);
		$firstParty = new FirstPartyPaths([$appRoot]);

		return new TemplateRecognizer(
			self::createReflectionProvider(),
			new MethodSummaries(self::getRichParser()),
			new VendorBoundary(Closure::fromCallable([$firstParty, 'contains'])),
			new CallResolver(),
			null,
		);
	}

	public function testTemplateLocatorInputsAreProbedNotRead(): void
	{
		$appRoot = realpath(__DIR__ . '/Fixtures/App');
		self::assertNotFalse($appRoot);
		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries(self::getRichParser()),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
			null,
			[],
			[new LocatedMailerLocator()],
		);

		$facts = $walk->factsFor(LocatedNotifier::class);
		$locatorFile = $appRoot . '/LocatedMailerLocator.php';
		self::assertNotContains($locatorFile, $facts->getReadSet());
		self::assertContains(
			$appRoot . '/LocatedMailerReplica.php',
			$facts->getReadSet(),
			'The template parameters of welcome() are typed by the scope, which depends on the replica it calls.',
		);

		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);
		$probed = [];
		foreach ($discovery->getExistenceSet() as $probe) {
			$probed[$probe['path']] = $probe['kind'];
		}

		self::assertSame(DiscoveryFact::PROBE_CONTENT, $probed[$locatorFile] ?? null);
		self::assertSame(DiscoveryFact::PROBE_CONTENT, $probed[$appRoot . '/LocatedMailerReplica.php'] ?? null);
		self::assertSame("'x'", $facts->getRenderContexts()[0]->getVariables()['name']['type']);
	}

	private function walk(?string $containerLoaderFile = null, string $root = 'App'): RenderFactsAssembler
	{
		$appRoot = realpath(__DIR__ . '/Fixtures/' . $root);
		self::assertNotFalse($appRoot);

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries(self::getRichParser()),
			[$appRoot],
			new TemplateFactoryDefaultResolver($containerLoaderFile),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

	private static function getRichParser(): Parser
	{
		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return $parser;
	}

	public function testUnresolvableClassReturnsEmpty(): void
	{
		$facts = $this->walk()->factsFor('Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\App\\DoesNotExist');

		self::assertSame([], $facts->getReadSet());
		self::assertSame([], $facts->getAssignments());
		self::assertNull($facts->getTemplateClass());
	}

	public function testPresenterFixtureQualifies(): void
	{
		$facts = $this->walk()->factsFor(SamplePresenter::class);

		self::assertSame([$this->fileOf(SamplePresenter::class)], $facts->getReadSet());
	}

	public function testLegacySurfaceBaseControlDescendantQualifiesStructurally(): void
	{
		$facts = $this->walk()->factsFor(LegacyBaseControlDescendantFixture::class);

		// The vendor createTemplate() it inherits is followed, so its file is an input of the facts.
		self::assertSame(
			[$this->fileOf(LegacyBaseControlDescendantFixture::class), $this->fileOf(LegacyBaseControlReplica::class)],
			$facts->getReadSet(),
		);
	}

	public function testNamespacedSurfaceBaseControlDescendantQualifiesStructurally(): void
	{
		$facts = $this->walk()->factsFor(NamespacedBaseControlDescendantFixture::class);

		// The vendor createTemplate() it inherits is followed, so its file is an input of the facts.
		self::assertSame(
			[$this->fileOf(NamespacedBaseControlDescendantFixture::class), $this->fileOf(
				NamespacedBaseControlReplica::class,
			)],
			$facts->getReadSet(),
		);
		// A non-qualifying class yields the identical read-set but a null templateClass - only
		// the resolved surface discriminates.
		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(BridgeTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $templateClass->getChannel());
	}

	public function testGenericSurfaceBaseControlDescendantQualifiesStructurally(): void
	{
		$facts = $this->walk()->factsFor(GenericBaseControlDescendantFixture::class);

		// The vendor createTemplate() it inherits is followed, so its file is an input of the facts.
		self::assertSame(
			[$this->fileOf(GenericBaseControlDescendantFixture::class), $this->fileOf(
				GenericBaseControlReplica::class,
			)],
			$facts->getReadSet(),
		);
	}

	/**
	 * A plain vendor-Control descendant with no application base, no *Presenter name and no factory call qualifies by
	 * the vendor reflection surface.
	 */
	public function testPlainVendorControlDescendantQualifiesStructurallyWithZeroConfig(): void
	{
		$facts = $this->walk()->factsFor(PlainVendorControlFixture::class);

		self::assertSame([$this->fileOf(PlainVendorControlFixture::class)], $facts->getReadSet());
		self::assertArrayHasKey('statusText', $facts->getAssignments());
		self::assertCount(1, $facts->getRenderSites());
	}

	public function testVendorPresenterDescendantWithNoOverrideQualifiesStructurally(): void
	{
		$facts = $this->walk()->factsFor(VendorSurfaceDescendantFixture::class);

		self::assertSame([$this->fileOf(VendorSurfaceDescendantFixture::class)], $facts->getReadSet());
		self::assertArrayHasKey('fromVendorSurface', $facts->getAssignments());
	}

	/** The presenter name alone does not qualify, and a non-template $template property is no origin. */
	public function testPresenterClassNameSuffixAloneDoesNotQualify(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedNameOnlyPresenter::class);

		self::assertSame([$this->fileOf(UnrelatedNameOnlyPresenter::class)], $facts->getReadSet());
		self::assertSame([], $facts->getAssignments());
		self::assertNull($facts->getTemplateClass());
	}

	/**
	 * The fixture's only surface is the native getTemplate() return type: qualification and the template class come
	 * from it.
	 */
	public function testGetTemplateOnlySurfaceQualifiesAndResolvesItsReturnType(): void
	{
		$facts = $this->walk()->factsFor(GetTemplateOnlySurfaceFixture::class);

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(DefaultTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	public function testNonTemplateIshGetTemplateReturnTypeDoesNotQualify(): void
	{
		$facts = $this->walk()->factsFor(NonTemplateIshGetTemplateFixture::class);

		self::assertSame([$this->fileOf(NonTemplateIshGetTemplateFixture::class)], $facts->getReadSet());
		self::assertNull($facts->getTemplateClass());
	}

	/** A local from a trusted getTemplate() call yields assignment facts and a render site. */
	public function testGetTemplateProvenancedLocalYieldsAssignmentsAndARenderSite(): void
	{
		$facts = $this->walk()->factsFor(GetTemplateOnlySurfaceFixture::class);
		$assignments = $facts->getAssignments();

		self::assertArrayHasKey('heading', $assignments);
		self::assertSame("'from-get-template'", $assignments['heading']->getTypeString());
		self::assertSame(Certainty::HAPPENS, $assignments['heading']->getCertainty());

		self::assertArrayHasKey('subtitle', $assignments);
		self::assertSame(Certainty::MAYBE, $assignments['subtitle']->getCertainty());

		self::assertCount(1, $facts->getRenderSites());
	}

	/** An unrelated class's own static getTemplate() returning void is no origin. */
	public function testExplicitFqcnStaticGetTemplateIsNotTrusted(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedGetTemplateReceiverPresenter::class);

		self::assertArrayNotHasKey('subject', $facts->getAssignments());
	}

	public function testOwnGetTemplateWithNonTemplateIshReturnTypeIsNotProvenanceTracked(): void
	{
		$facts = $this->walk()->factsFor(NonTemplateIshOwnGetTemplatePresenter::class);

		self::assertArrayNotHasKey('boom', $facts->getAssignments());
	}

	public function testCreateTemplateCallerQualifies(): void
	{
		$facts = $this->walk()->factsFor(MailerLikeFixture::class);

		self::assertSame([$this->fileOf(MailerLikeFixture::class)], $facts->getReadSet());
	}

	/** The inherited vendor createTemplate() body passes the component itself as the factory's control. */
	public function testInheritedVendorCreateTemplatePassesTheComponentItself(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_SELF,
			$this->walk()->factsFor(PlainVendorControlFixture::class)->getCreateTemplateControl(),
		);
	}

	public function testStandaloneFactoryCallPassesNoControl(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_NONE,
			$this->walk()->factsFor(ControlArgumentStandaloneFactory::class)->getCreateTemplateControl(),
		);
	}

	/** A component whose override replaced the vendor body and calls the factory standalone passes no control. */
	public function testComponentOverridingCreateTemplateWithAStandaloneCallPassesNoControl(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_NONE,
			$this->walk()->factsFor(ControlArgumentOverrideFactoryControl::class)->getCreateTemplateControl(),
		);
	}

	public function testExplicitThisArgumentIsTheComponentItself(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_SELF,
			$this->walk()->factsFor(ControlArgumentExplicitThisControl::class)->getCreateTemplateControl(),
		);
	}

	/** An explicit null is the parameter default written out - the same no-control call. */
	public function testExplicitNullArgumentPassesNoControl(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_NONE,
			$this->walk()->factsFor(TemplateClassCreateTemplateArgPresenter::class)->getCreateTemplateControl(),
		);
	}

	public function testForeignControlArgumentResolvesToNeitherShape(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_OTHER,
			$this->walk()->factsFor(ControlArgumentForeignControl::class)->getCreateTemplateControl(),
		);
	}

	/**
	 * The vendor body invoked on another component's instance passes that component, so this renderer claims nothing.
	 */
	public function testVendorCreateTemplateOnAForeignReceiverIsNotThisComponent(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_OTHER,
			$this->walk()->factsFor(ControlArgumentForeignReceiverControl::class)->getCreateTemplateControl(),
		);
	}

	/** Two overrides deep, each delegating to its parent, the vendor body answers. */
	public function testDelegationChainResolvesToTheVendorBodyItEndsIn(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_SELF,
			$this->walk()->factsFor(ControlArgumentSelfChainLeaf::class)->getCreateTemplateControl(),
		);
	}

	/** The same chain ending in a base that bypasses the vendor body passes no control. */
	public function testDelegationChainEndingInAStandaloneCallPassesNoControl(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_NONE,
			$this->walk()->factsFor(ControlArgumentNoneChainLeaf::class)->getCreateTemplateControl(),
		);
	}

	/** A class creating templates both ways answers neither. */
	public function testDisagreeingCallSitesVoidTheAnswer(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_OTHER,
			$this->walk()->factsFor(ControlArgumentDisagreeingControl::class)->getCreateTemplateControl(),
		);
	}

	/** A trusted createTemplate() on a foreign service is never entered, so its argument stays unknown. */
	public function testForeignServiceCreateTemplateBodyIsNeverReadForItsArgument(): void
	{
		self::assertSame(
			PhpRenderFacts::CONTROL_OTHER,
			$this->walk()->factsFor(TemplateIshBuilderReceiverFixture::class)->getCreateTemplateControl(),
		);
	}

	/** No createTemplate() path at all: the argument stays unrecorded, unlike OTHER. */
	public function testNoCreateTemplatePathLeavesTheArgumentUnrecorded(): void
	{
		self::assertNull($this->walk()->factsFor(GetTemplateOnlySurfaceFixture::class)->getCreateTemplateControl());
	}

	/**
	 * A receiver that is no TemplateFactory but whose createTemplate() returns a template is trusted for qualification
	 * and provenance.
	 */
	public function testTemplateIshReturningServiceReceiverCreateTemplateIsTrusted(): void
	{
		$facts = $this->walk()->factsFor(TemplateIshBuilderReceiverFixture::class);

		self::assertArrayHasKey('subject', $facts->getAssignments());
		self::assertSame("'hi'", $facts->getAssignments()['subject']->getTypeString());
	}

	/** A same-named createTemplate() with a non-template return type does not expand the walked set. */
	public function testUnrelatedReceiverCreateTemplateDoesNotQualify(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedCreateTemplateReceiverFixture::class);

		// If the unpinned (any-receiver) match were still in effect, this class would qualify and
		// its ancestor's file would be pulled into the read set too - it must not be.
		self::assertSame([$this->fileOf(UnrelatedCreateTemplateReceiverFixture::class)], $facts->getReadSet());
		self::assertNotContains(
			$this->fileOf(UnrelatedCreateTemplateReceiverAncestorFixture::class),
			$facts->getReadSet(),
		);
	}

	public function testUnrelatedServiceDoesNotQualifyAndSkipsWalkingItsAncestor(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedServiceFixture::class);

		// Non-qualifying: own file is still pinned, but the ancestor is never even looked at,
		// unlike a qualifying class's boundary chain.
		self::assertSame([$this->fileOf(UnrelatedServiceFixture::class)], $facts->getReadSet());
		self::assertNotContains($this->fileOf(UnrelatedAncestorFixture::class), $facts->getReadSet());
	}

	public function testOwnFileIsAlwaysInReadSetForBothQualifyingAndNonQualifyingClasses(): void
	{
		$qualifying = $this->walk()->factsFor(SamplePresenter::class);
		self::assertContains($this->fileOf(SamplePresenter::class), $qualifying->getReadSet());

		$nonQualifying = $this->walk()->factsFor(UnrelatedServiceFixture::class);
		self::assertContains($this->fileOf(UnrelatedServiceFixture::class), $nonQualifying->getReadSet());
	}

	public function testAncestorMethodBodiesAreWalkedButNonAppAncestorIsNot(): void
	{
		$facts = $this->walk()->factsFor(BoundaryChildPresenter::class);

		self::assertContains($this->fileOf(BoundaryChildPresenter::class), $facts->getReadSet());
		self::assertContains($this->fileOf(BoundaryMiddleFixture::class), $facts->getReadSet());
		self::assertNotContains($this->fileOf(BoundaryOutsideFixture::class), $facts->getReadSet());
	}

	public function testHelperMethodFollowingCrossesIntoTheDeclaringTraitFile(): void
	{
		$facts = $this->walk()->factsFor(HelperFollowingPresenter::class);

		self::assertContains($this->fileOf(HelperFollowingPresenter::class), $facts->getReadSet());
		self::assertContains($this->fileOf(HelperSetterTrait::class), $facts->getReadSet());
	}

	/** The result of an unrelated same-named createTemplate() is not tracked as a template object. */
	public function testUnrelatedReceiverCreateTemplateIsNotProvenanceTracked(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedProvenanceReceiverPresenter::class);

		self::assertArrayNotHasKey('subject', $facts->getAssignments());
	}

	public function testTemplateFactoryReceiverCreateTemplateIsStillProvenanceTracked(): void
	{
		$facts = $this->walk()->factsFor(TemplateFactoryProvenanceReceiverPresenter::class);

		self::assertArrayHasKey('subject', $facts->getAssignments());
		self::assertSame("'hi'", $facts->getAssignments()['subject']->getTypeString());
	}

	/** The entry class's own createTemplate() returning a non-template is not trusted either. */
	public function testOwnCreateTemplateWithNonTemplateIshReturnTypeIsNotProvenanceTracked(): void
	{
		$facts = $this->walk()->factsFor(NonTemplateIshOwnCreateTemplatePresenter::class);

		self::assertArrayNotHasKey('boom', $facts->getAssignments());
	}

	public function testHelperFollowingTerminatesOnATraitMutualRecursionCycle(): void
	{
		$facts = $this->walk()->factsFor(CycleTerminationPresenter::class);

		self::assertContains($this->fileOf(CycleTerminationPresenter::class), $facts->getReadSet());
		self::assertContains($this->fileOf(CycleHelperTrait::class), $facts->getReadSet());
	}

	// --- self::/parent:: are lexically scoped to the class whose body contains the call (the
	// declaring class currently being walked), while $this->/static:: stay bound to the entry
	// class (dynamic dispatch / late static binding). A three-level chain where each level
	// overrides the same method makes the four forms resolve to three different classes when they
	// are correct, so any conflation is immediately visible.

	public function testResolveCallReceiverClassSelfIsLexicallyScopedToTheDeclaringClass(): void
	{
		$result = $this->invokeResolveCallReceiverClass(
			new StaticCall(new Name('self'), 'target'),
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertNotNull($result);
		self::assertSame(LexicalScopeMiddleFixture::class, $result->getName());
	}

	public function testResolveCallReceiverClassParentIsLexicallyScopedToTheDeclaringClassParent(): void
	{
		$result = $this->invokeResolveCallReceiverClass(
			new StaticCall(new Name('parent'), 'target'),
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertNotNull($result);
		self::assertSame(LexicalScopeBaseFixture::class, $result->getName());
	}

	public function testResolveCallReceiverClassStaticIsLateStaticBoundToTheEntryClass(): void
	{
		$result = $this->invokeResolveCallReceiverClass(
			new StaticCall(new Name('static'), 'target'),
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertNotNull($result);
		self::assertSame(LexicalScopeEntryPresenter::class, $result->getName());
	}

	public function testResolveCallReceiverClassThisIsDynamicallyBoundToTheEntryClass(): void
	{
		$result = $this->invokeResolveCallReceiverClass(
			new MethodCall(new Variable('this'), 'target'),
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertNotNull($result);
		self::assertSame(LexicalScopeEntryPresenter::class, $result->getName());
	}

	public function testSelfCallFixCrossesIntoTheBaseClasssOwnTraitInsteadOfTheEntrysOverride(): void
	{
		$facts = $this->walk()->factsFor(LexicalCallEntryPresenter::class);

		// self::traitTarget() is called from LexicalCallBaseFixture's own body, so it must resolve
		// to that class's own (trait-provided) traitTarget(), not the entry class's override -
		// observable here because the trait file is reachable ONLY via call-following.
		self::assertContains($this->fileOf(LexicalTraitTargetTrait::class), $facts->getReadSet());

		$assignment = $facts->getAssignments()['traitVar'];
		$sites = $assignment->getSites();
		self::assertCount(2, $sites);
		self::assertContains($this->fileOf(LexicalTraitTargetTrait::class), array_column($sites, 'file'));
	}

	public function testLiteralRhsTypesAreTheExactLiteralTypes(): void
	{
		$facts = $this->walk()->factsFor(LiteralAssignmentPresenter::class);
		$assignments = $facts->getAssignments();

		self::assertSame("'hello'", $assignments['str']->getTypeString());
		self::assertSame('42', $assignments['num']->getTypeString());
		self::assertSame('3.14', $assignments['flt']->getTypeString());
		self::assertSame('true', $assignments['flag']->getTypeString());
		self::assertSame('null', $assignments['nil']->getTypeString());
		self::assertSame('array{1, 2, 3}', $assignments['arr']->getTypeString());
		self::assertSame(LiteralAssignmentTarget::class, $assignments['obj']->getTypeString());

		foreach ($assignments as $assignment) {
			self::assertSame(Certainty::HAPPENS, $assignment->getCertainty());
		}
	}

	public function testMethodReturnRhsResolvesReflectedNullableReturnType(): void
	{
		$facts = $this->walk()->factsFor(MethodReturnRhsPresenter::class);

		$assignment = $facts->getAssignments()['found'];
		self::assertSame(MethodReturnRhsEntity::class . '|null', $assignment->getTypeString());
		self::assertSame(Certainty::HAPPENS, $assignment->getCertainty());
	}

	public function testPropertyRhsResolvesDeclaredPropertyType(): void
	{
		$facts = $this->walk()->factsFor(PropertyRhsPresenter::class);

		$assignment = $facts->getAssignments()['obj'];
		self::assertSame(PropertyRhsSource::class, $assignment->getTypeString());
	}

	public function testDynamicCallRhsIsTypedByTheScope(): void
	{
		$facts = $this->walk()->factsFor(UnresolvableRhsPresenter::class);

		$assignment = $facts->getAssignments()['x'];
		self::assertSame('string', $assignment->getTypeString());
	}

	public function testUnconditionalAssignmentIsHappensAndConditionalIsMaybe(): void
	{
		$facts = $this->walk()->factsFor(ConditionalCertaintyPresenter::class);
		$assignments = $facts->getAssignments();

		self::assertSame(Certainty::HAPPENS, $assignments['definite']->getCertainty());
		self::assertSame(Certainty::MAYBE, $assignments['maybe']->getCertainty());
	}

	public function testAssignmentsInBothBranchesUnionTypesAndAreCertain(): void
	{
		$facts = $this->walk()->factsFor(UnionAcrossBranchesPresenter::class);

		$assignment = $facts->getAssignments()['x'];
		self::assertSame(Certainty::HAPPENS, $assignment->getCertainty());

		$members = explode('|', $assignment->getTypeString());
		sort($members);
		self::assertSame(["'foo'", '5'], $members);
	}

	public function testReassignmentInLinearBodyLastWinsButAllSitesAreRecorded(): void
	{
		$facts = $this->walk()->factsFor(ReassignmentPresenter::class);

		$assignment = $facts->getAssignments()['x'];
		self::assertSame('5', $assignment->getTypeString());
		self::assertSame(Certainty::HAPPENS, $assignment->getCertainty());
		self::assertCount(2, $assignment->getSites());

		$file = $this->fileOf(ReassignmentPresenter::class);
		self::assertSame([
			['file' => $file, 'line' => 16],
			['file' => $file, 'line' => 17],
		], $assignment->getSites());
	}

	public function testHelperMethodAssignmentIsMaybeWhereTheHelperOrItsCallIsConditional(): void
	{
		$facts = $this->walk()->factsFor(HelperConditionalityPresenter::class);
		$assignments = $facts->getAssignments();

		// Unconditional in its own body, but called only conditionally from actionDefault().
		self::assertSame(Certainty::MAYBE, $assignments['fromUnconditionalHelper']->getCertainty());

		// Called unconditionally from actionDefault(), but conditional inside its own body.
		self::assertSame(Certainty::MAYBE, $assignments['fromConditionalHelper']->getCertainty());
	}

	/** Set on every path, by the unconditional write or by both: certain, with both types. */
	public function testConditionalWriteAfterAnEstablishedUnconditionalWriteStaysCertain(): void
	{
		$facts = $this->walk()->factsFor(ConditionalAfterUnconditionalPresenter::class);

		$assignment = $facts->getAssignments()['x'];
		self::assertSame(Certainty::HAPPENS, $assignment->getCertainty());

		$members = explode('|', $assignment->getTypeString());
		sort($members);
		self::assertSame(["'foo'", '5'], $members);
	}

	public function testForeachBodyAssignmentIsMaybe(): void
	{
		$facts = $this->walk()->factsFor(LoopBodyCertaintyPresenter::class);

		self::assertSame(Certainty::MAYBE, $facts->getAssignments()['fromForeach']->getCertainty());
	}

	public function testWhileBodyAssignmentIsMaybe(): void
	{
		$facts = $this->walk()->factsFor(LoopBodyCertaintyPresenter::class);

		self::assertSame(Certainty::MAYBE, $facts->getAssignments()['fromWhile']->getCertainty());
	}

	/**
	 * A same-named setFile() on a non-template receiver is not recorded, while the class's $this->template->setFile()
	 * is.
	 */
	public function testSetFileReceiverFilterExcludesNonTemplateReceiverButRecordsTheRealOne(): void
	{
		$facts = $this->walk()->factsFor(SetFileReceiverFilterPresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_LITERAL, $targets[0]->getKind());
		self::assertSame(
			dirname($this->fileOf(SetFileReceiverFilterPresenter::class)) . '/real.latte',
			$targets[0]->getPath(),
		);
		self::assertSame(Certainty::HAPPENS, $targets[0]->getCertainty());
	}

	public function testSetFileConventionDerivableSelfMethodCallHasNullPath(): void
	{
		$facts = $this->walk()->factsFor(SetFileConventionPresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_CONVENTION, $targets[0]->getKind());
		self::assertNull($targets[0]->getPath());
	}

	public function testSetFileOpaqueVariableIndirectionHasNullPath(): void
	{
		$facts = $this->walk()->factsFor(SetFileOpaquePresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_OPAQUE, $targets[0]->getKind());
		self::assertNull($targets[0]->getPath());
	}

	public function testSetFileInsideConditionalIsMaybeCertainty(): void
	{
		$facts = $this->walk()->factsFor(SetFileConditionalPresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_LITERAL, $targets[0]->getKind());
		self::assertSame(Certainty::MAYBE, $targets[0]->getCertainty());
	}

	public function testSetFileOnAProvenancedLocalIsStillRecorded(): void
	{
		$facts = $this->walk()->factsFor(SetFileProvenancedLocalPresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_LITERAL, $targets[0]->getKind());
		self::assertSame(
			dirname($this->fileOf(SetFileProvenancedLocalPresenter::class)) . '/via-local.latte',
			$targets[0]->getPath(),
		);
	}

	public function testRenderSiteLiteralArgResolvesTheNewLiteralPathField(): void
	{
		$facts = $this->walk()->factsFor(RenderSiteLiteralPresenter::class);
		$sites = $facts->getRenderSites();

		self::assertCount(1, $sites);
		self::assertTrue($sites[0]->hasFileArg());
		self::assertSame(
			dirname($this->fileOf(RenderSiteLiteralPresenter::class)) . '/foo.latte',
			$sites[0]->getLiteralPath(),
		);
	}

	public function testRenderSiteWithNoArgHasFileArgPresentFalseAndNullLiteralPath(): void
	{
		$facts = $this->walk()->factsFor(RenderSiteNoArgPresenter::class);
		$sites = $facts->getRenderSites();

		self::assertCount(1, $sites);
		self::assertFalse($sites[0]->hasFileArg());
		self::assertNull($sites[0]->getLiteralPath());
	}

	public function testRenderSiteArgumentAMethodReturnsIsTheLiteralItReturns(): void
	{
		$facts = $this->walk()->factsFor(RenderSiteNonLiteralArgPresenter::class);
		$sites = $facts->getRenderSites();

		self::assertCount(1, $sites);
		self::assertTrue($sites[0]->hasFileArg());
		self::assertSame('dynamic.latte', $sites[0]->getLiteralPath());
	}

	/** Rendering an unrelated child control is not recorded, while the template's render() is. */
	public function testRenderSiteUnrelatedReceiverIsNotRecorded(): void
	{
		$facts = $this->walk()->factsFor(RenderSiteUnrelatedReceiverPresenter::class);

		self::assertCount(1, $facts->getRenderSites());
	}

	public function testGenericBindingChannelResolvesTheExtendsTagGenericArgument(): void
	{
		$facts = $this->walk()->factsFor(GenericBaseControlDescendantFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(DefaultTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	/** The reflection ladder resolves through inherited surface members, not only the entry class's PHPDoc. */
	public function testInheritedSurfaceResolvesTemplateClassThroughTheReflectionLadder(): void
	{
		$facts = $this->walk()->factsFor(LegacyBaseControlDescendantFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(BridgeTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	/** A vendor-only surface resolves to the container-configured TemplateFactory default where there is one. */
	public function testUnresolvedSurfaceResolvesToTheContainerConfiguredTemplateFactoryDefault(): void
	{
		$facts = $this->walk(self::FactoryDefaultContainerLoaderFile)
			->factsFor(VendorSurfaceDescendantFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(FixtureFactoryDefaultTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_DEFAULT, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	public function testUnresolvedSurfaceWithoutAContainerFallsToTheTemplateInterfaceFloor(): void
	{
		$facts = $this->walk()->factsFor(VendorSurfaceDescendantFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(UiTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	public function testContainerWithoutABridgeTemplateFactoryFallsToTheTemplateInterfaceFloor(): void
	{
		$facts = $this->walk(self::FactoryDefaultContainerLoaderNoFactoryFile)
			->factsFor(VendorSurfaceDescendantFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(UiTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
	}

	public function testCreateTemplateArgChannelReadsTheExplicitClassConstArgument(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassCreateTemplateArgPresenter::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetOne::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	public function testConditionalCreateTemplateArgIsMaybeCertainty(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassConditionalCreateTemplatePresenter::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $templateClass->getChannel());
		self::assertSame(Certainty::MAYBE, $templateClass->getCertainty());
	}

	public function testNewChannelReadsTheReturnedNewExpressionInACreateTemplateOverride(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassNewChannelPresenter::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetTwo::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_NEW, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	public function testFactoryStaticChannelReadsTheExplicitStaticCreateCall(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassFactoryStaticPresenter::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetThree::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	/**
	 * PHPDoc outranks every other channel, and a disagreeing createTemplate() class argument lowers the certainty to
	 * maybe.
	 */
	public function testPhpdocChannelOutranksCreateTemplateArgAndTheConflictForcesMaybe(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassPhpdocOverridePresenter::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetOne::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_PHPDOC, $templateClass->getChannel());
		self::assertSame(Certainty::MAYBE, $templateClass->getCertainty());
	}

	/**
	 * A createTemplate() class argument outranks the generic BaseControl binding, and a disagreement lowers the
	 * certainty to maybe.
	 */
	public function testCreateTemplateArgOutranksGenericBindingAndTheConflictForcesMaybe(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassConflictFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetTwo::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $templateClass->getChannel());
		self::assertSame(Certainty::MAYBE, $templateClass->getCertainty());
	}

	/** Agreeing channels keep the winning channel's own certainty. */
	public function testAgreeingChannelsKeepTheWinnersNaturalCertaintyWithoutDowngrade(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassAgreementFixture::class);
		$templateClass = $facts->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetOne::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	/**
	 * Two manual-factory classes in one channel are both recorded, in walk order, with their sites; the primary stays
	 * the first.
	 */
	public function testEverySameChannelCandidateIsRecordedWithItsSites(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassMultiCandidatePresenter::class);

		$candidates = $facts->getTemplateClassCandidates();
		self::assertCount(2, $candidates);
		self::assertSame(TemplateClassChannelTargetThree::class, $candidates[0]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $candidates[0]->getChannel());
		self::assertSame(Certainty::HAPPENS, $candidates[0]->getCertainty());
		self::assertSame([12], $candidates[0]->getSites());
		self::assertSame(TemplateClassChannelTargetFour::class, $candidates[1]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $candidates[1]->getChannel());
		self::assertSame(Certainty::HAPPENS, $candidates[1]->getCertainty());
		self::assertSame([13], $candidates[1]->getSites());

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetThree::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $templateClass->getChannel());
		self::assertSame(Certainty::HAPPENS, $templateClass->getCertainty());
	}

	/** A class observed twice in one channel is one candidate with both sites and the first observation's certainty. */
	public function testRepeatObservationsOfOneCandidateMergeSitesAndKeepTheFirstCertainty(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassRepeatedObservationPresenter::class);

		$candidates = $facts->getTemplateClassCandidates();
		self::assertCount(1, $candidates);
		self::assertSame(TemplateClassChannelTargetThree::class, $candidates[0]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $candidates[0]->getChannel());
		self::assertSame(Certainty::MAYBE, $candidates[0]->getCertainty());
		self::assertSame([16, 19], $candidates[0]->getSites());

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetThree::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_FACTORY_STATIC, $templateClass->getChannel());
		self::assertSame(Certainty::MAYBE, $templateClass->getCertainty());
	}

	public function testCandidatesFromDistinctChannelsAreAllPreservedAlongsideTheResolvedPrimary(): void
	{
		$facts = $this->walk()->factsFor(TemplateClassConflictFixture::class);

		$candidates = $facts->getTemplateClassCandidates();
		self::assertCount(3, $candidates);
		self::assertSame(TemplateClassChannelTargetOne::class, $candidates[0]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $candidates[0]->getChannel());
		self::assertSame(Certainty::HAPPENS, $candidates[0]->getCertainty());
		self::assertSame([], $candidates[0]->getSites());
		self::assertSame(TemplateClassChannelTargetOne::class, $candidates[1]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CONVENTION, $candidates[1]->getChannel());
		self::assertSame(Certainty::HAPPENS, $candidates[1]->getCertainty());
		self::assertSame([23], $candidates[1]->getSites());
		self::assertSame(TemplateClassChannelTargetTwo::class, $candidates[2]->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $candidates[2]->getChannel());
		self::assertSame(Certainty::HAPPENS, $candidates[2]->getCertainty());
		self::assertSame([28], $candidates[2]->getSites());

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassChannelTargetTwo::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_CREATE_TEMPLATE, $templateClass->getChannel());
		self::assertSame(Certainty::MAYBE, $templateClass->getCertainty());
	}

	public function testFloorResolvedClassHasAnEmptyCandidateList(): void
	{
		$facts = $this->walk()->factsFor(VendorSurfaceDescendantFixture::class);

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
		self::assertSame([], $facts->getTemplateClassCandidates());
	}

	/**
	 * parent::createTemplate() into a local, then setFile() and dynamic-property writes on that local, are recognised.
	 */
	public function testParentCreateTemplateStaticCallIsTrustedAndTheRealConventionShapeIsRecorded(): void
	{
		$facts = $this->walk()->factsFor(ParentCreateTemplateConventionFixture::class);

		$targets = $facts->getSetFileTargets();
		self::assertCount(1, $targets);
		self::assertSame(SetFileFact::KIND_CONVENTION, $targets[0]->getKind());

		self::assertArrayHasKey('currency', $facts->getAssignments());
		self::assertSame("'CZK'", $facts->getAssignments()['currency']->getTypeString());
	}

	/** An explicit-FQCN static createTemplate() on a class whose own createTemplate() returns a template is trusted. */
	public function testExplicitFqcnStaticCreateTemplateWithTemplateIshReturnIsTrusted(): void
	{
		$facts = $this->walk()->factsFor(TrustedStaticCreateTemplateReceiverPresenter::class);

		self::assertArrayHasKey('subject', $facts->getAssignments());
		self::assertSame("'hi'", $facts->getAssignments()['subject']->getTypeString());
	}

	/** An unrelated class's own static createTemplate() returning void, called by its FQCN, is not trusted. */
	public function testExplicitFqcnStaticCreateTemplateIsNotTrusted(): void
	{
		$facts = $this->walk()->factsFor(UnrelatedStaticCreateTemplateReceiverPresenter::class);

		self::assertArrayNotHasKey('subject', $facts->getAssignments());
	}

	/**
	 * @return iterable<string, array{0: StaticCall, 1: bool}>
	 */
	public function provideStaticCreateTemplateTrustCases(): iterable
	{
		yield 'self is trusted' => [new StaticCall(new Name('self'), 'createTemplate'), true];
		yield 'parent is trusted' => [new StaticCall(new Name('parent'), 'createTemplate'), true];
		yield 'static is trusted' => [new StaticCall(new Name('static'), 'createTemplate'), true];
		yield 'unknown FQCN is not trusted' => [new StaticCall(new Name('SomeOtherClass'), 'createTemplate'), false];
		yield 'wrong method name is not trusted' => [new StaticCall(new Name('parent'), 'somethingElse'), false];
	}

	/**
	 * @dataProvider provideStaticCreateTemplateTrustCases
	 */
	public function testIsTrustedCreateTemplateCallLexicalFormsPerTask3Rules(StaticCall $call, bool $expected): void
	{
		$result = $this->invokeIsTrustedCreateTemplateCall(
			$call,
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertSame($expected, $result);
	}

	/**
	 * @return iterable<string, array{0: StaticCall, 1: bool}>
	 */
	public function provideStaticGetTemplateTrustCases(): iterable
	{
		yield 'self is trusted' => [new StaticCall(new Name('self'), 'getTemplate'), true];
		yield 'parent is trusted' => [new StaticCall(new Name('parent'), 'getTemplate'), true];
		yield 'static is trusted' => [new StaticCall(new Name('static'), 'getTemplate'), true];
		yield 'unknown FQCN is not trusted' => [new StaticCall(new Name('SomeOtherClass'), 'getTemplate'), false];
		yield 'wrong method name is not trusted' => [new StaticCall(new Name('parent'), 'somethingElse'), false];
	}

	/**
	 * @dataProvider provideStaticGetTemplateTrustCases
	 */
	public function testGetTemplateOriginTrustMirrorsCreateTemplateAcrossLexicalForms(
		StaticCall $call,
		bool $expected
	): void
	{
		$result = $this->invokeIsTemplateOrigin(
			$call,
			LexicalScopeEntryPresenter::class,
			LexicalScopeMiddleFixture::class,
		);

		self::assertSame($expected, $result);
	}

	public function testMalformedGenericExtendsWithNoTypeArgumentDegradesToTheFloor(): void
	{
		$templateClass = $this->walk()->factsFor(GenericBindingBareExtendsFixture::class)->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
	}

	public function testGenericExtendsArgumentResolvingToAnUnknownClassDegradesToTheFloor(): void
	{
		$templateClass = $this->walk()->factsFor(GenericBindingUnresolvableArgFixture::class)->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
	}

	public function testPhpdocPropertyTagWithAUnionTypeDegradesToTheFloor(): void
	{
		$templateClass = $this->walk()->factsFor(TemplateClassPhpdocUnionTypePresenter::class)->getTemplateClass();

		self::assertNotNull($templateClass);
		self::assertSame(UiTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
	}

	public function testANameGoingOnInLowercasePastTheDispatchPrefixGivesNoView(): void
	{
		self::assertSame(
			['default'],
			array_keys($this->walk(null, 'Edges')->factsFor(LowercaseDispatchPresenter::class)->getViews()),
		);
	}

	public function testEachTraitFileReachedTwiceIsReadOnce(): void
	{
		self::assertSame(
			[
				$this->fileOf(DiamondLeftTrait::class),
				$this->fileOf(DiamondRightTrait::class),
				$this->fileOf(DiamondSharedTrait::class),
				$this->fileOf(DiamondTraitControl::class),
			],
			$this->walk(null, 'Edges')->factsFor(DiamondTraitControl::class)->getReadSet(),
		);
	}

	/**
	 * A file named by the return of a method a parent outside the application declares is the view's candidate, the
	 * parent's file an input; a method the class does not have names none.
	 */
	public function testAConventionMethodOfAParentOutsideTheApplicationNamesTheFile(): void
	{
		$facts = $this->walk(null, 'Edges')->factsFor(InheritedConventionPresenter::class);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		$candidates = [];
		foreach ($discovery->getViewCandidates() as $view => $viewCandidates) {
			foreach ($viewCandidates as $candidate) {
				$candidates[$view][] = [$candidate->getPath(), $candidate->exists(), $candidate->getKind()];
			}
		}

		self::assertSame(['default', 'missing'], array_keys($facts->getViews()));
		self::assertSame(
			['default' => [['App/discoveryBranch.latte', true, CandidatePath::KIND_CONVENTION]]],
			$candidates,
		);
		self::assertSame(
			[$this->fileOf(InheritedConventionPresenter::class), $this->fileOf(OutsideConventionPresenter::class)],
			$facts->getReadSet(),
		);
	}

	/** A file a helper names by a method of its own is the helper's, not the one of the presenter's method of that name. */
	public function testAConventionMethodIsTheOneOfTheClassHoldingTheSite(): void
	{
		$facts = $this->walk(null, 'Edges')->factsFor(HelperConventionPresenter::class);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		$candidates = [];
		foreach ($discovery->getViewCandidates() as $view => $viewCandidates) {
			foreach ($viewCandidates as $candidate) {
				$candidates[$view][] = [$candidate->getPath(), $candidate->exists(), $candidate->getKind()];
			}
		}

		self::assertSame(
			['default' => [['App/discoveryStaticReturn.latte', true, CandidatePath::KIND_CONVENTION]]],
			$candidates,
		);
		self::assertSame(
			[$this->fileOf(ConventionHelper::class), $this->fileOf(HelperConventionPresenter::class)],
			$facts->getReadSet(),
		);
	}

	/**
	 * A script renders through an engine it creates past a class it cannot name, through a template it creates; one that
	 * does not parse renders nothing, its own file the only input.
	 */
	public function testAScriptRendersThroughWhatItCreates(): void
	{
		$root = TempDirectory::path('script-renderers');
		FileSystem::write($root . '/App/broken.php', "<?php\nfunction (\n");
		FileSystem::write($root . '/App/engine.php', <<<'PHP'
<?php

$x = new $class();
$latte = new Latte\Engine();
echo $latte->renderToString(__DIR__ . '/t.latte');

PHP);
		FileSystem::write($root . '/App/created.php', <<<'PHP'
<?php

function mail(Nette\Application\UI\Control $control): string
{
	return $control->createTemplate()->renderToString(__DIR__ . '/t.latte');
}

PHP);
		FileSystem::write($root . '/App/t.latte', '');
		$appRoot = realpath($root . '/App');
		self::assertNotFalse($appRoot);

		$assembler = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries(self::getRichParser()),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);

		$described = [];
		foreach (['broken', 'engine', 'created'] as $name) {
			$script = 'App/' . $name . '.php';
			$facts = $assembler->factsFor($script);
			$contexts = [];
			foreach ($facts->getRenderContexts() as $context) {
				$contexts[] = $context->getLabel() . ' ' . $context->getFile();
			}

			$described[$name] = [
				$assembler->nonRenderingFactsFor($script) === null,
				$facts->getReadSet() === [$appRoot . '/' . $name . '.php'],
				$contexts,
			];
		}

		self::assertSame(
			[
				'broken' => [false, true, []],
				'engine' => [true, true, ['App/engine.php App/t.latte']],
				'created' => [true, true, ['mail() App/t.latte']],
			],
			$described,
		);
	}

	/** afterRender() runs after each earlier write, so its view is the only written one any path sends. */
	public function testActionAndRenderMethodNamesAndTheWrittenViewsPathsSendYieldTheViewSet(): void
	{
		$facts = $this->walk()->factsFor(LifecycleViewsPresenter::class);
		$views = $facts->getViews();

		self::assertSame(['afterR', 'default', 'detail', 'other'], array_keys($views));
		self::assertFalse($facts->hasOpenViewSet());

		$file = $this->fileOf(LifecycleViewsPresenter::class);

		self::assertSame('default', $views['default']->getName());
		self::assertSame(Certainty::HAPPENS, $views['default']->getCertainty());
		self::assertSame(['actionDefault'], $views['default']->getSources());
		self::assertSame([['file' => $file, 'line' => 22]], $views['default']->getSites());

		self::assertSame(['renderDetail'], $views['detail']->getSources());
		self::assertSame(['actionOther'], $views['other']->getSources());

		self::assertSame(Certainty::HAPPENS, $views['afterR']->getCertainty());
		$sources = $views['afterR']->getSources();
		self::assertCount(1, $sources);
		self::assertInstanceOf(MutationFact::class, $sources[0]);
		self::assertSame(MutationFact::KIND_SET_VIEW, $sources[0]->getKind());
		self::assertSame(MutationFact::PHASE_AFTER_RENDER, $sources[0]->getPhase());
		self::assertSame([['file' => $file, 'line' => 44]], $views['afterR']->getSites());
	}

	public function testViewMutationsAreLifecycleOrderedAndPhaseTagged(): void
	{
		$facts = $this->walk()->factsFor(LifecycleViewsPresenter::class);

		// checkRequirements() runs in the startup step; afterRender() still precedes the view's resolution.
		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_STARTUP, MutationFact::EFFECTIVE_YES, 14, 'fromStartup'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_STARTUP, MutationFact::EFFECTIVE_YES, 19, 'fromCheck'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_ACTION, MutationFact::EFFECTIVE_YES, 29, 'conditional'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_BEFORE_RENDER, MutationFact::EFFECTIVE_YES, 39, 'altBefore'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_AFTER_RENDER, MutationFact::EFFECTIVE_YES, 44, 'afterR'],
		], self::mutationTuples($facts->getMutations()));
	}

	public function testHelperReachableFromTwoPhasesIsEffectiveMaybe(): void
	{
		$facts = $this->walk()->factsFor(TwoPhaseHelperViewPresenter::class);

		$mutations = $facts->getMutations();
		self::assertCount(1, $mutations);
		self::assertSame(MutationFact::KIND_SET_VIEW, $mutations[0]->getKind());
		self::assertSame(MutationFact::PHASE_BEFORE_RENDER, $mutations[0]->getPhase());
		self::assertSame(MutationFact::EFFECTIVE_MAYBE, $mutations[0]->getEffectiveness());
		self::assertSame('contested', $mutations[0]->getArgument());

		// The write in beforeRender() sends the view on every path; the one in shutdown() changes nothing.
		$views = $facts->getViews();
		self::assertSame(['contested'], array_keys($views));
		self::assertSame(Certainty::HAPPENS, $views['contested']->getCertainty());
	}

	public function testShutdownOnlyReachableViewMutationsAreIneffectiveAndExcludedFromViews(): void
	{
		$facts = $this->walk()->factsFor(ShutdownOnlyViewPresenter::class);

		self::assertSame([], $facts->getViews());
		self::assertFalse($facts->hasOpenViewSet());

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SHUTDOWN, MutationFact::EFFECTIVE_NO, 13, 'never'],
			[MutationFact::KIND_SET_ACTION, MutationFact::PHASE_SHUTDOWN, MutationFact::EFFECTIVE_NO, 19, 'late'],
		], self::mutationTuples($facts->getMutations()));
	}

	public function testPublicHelperReachableOnlyFromShutdownDegradesToMaybeAndKeepsItsViews(): void
	{
		$facts = $this->walk()->factsFor(PublicShutdownHelperViewPresenter::class);

		// A public method may also be called from outside at any time, so a write reached through it in shutdown()
		// proves nothing - MAYBE, not EFFECTIVE_NO, the private callee included.
		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SHUTDOWN, MutationFact::EFFECTIVE_MAYBE, 18, 'late'],
			[MutationFact::KIND_SET_ACTION, MutationFact::PHASE_SHUTDOWN, MutationFact::EFFECTIVE_MAYBE, 24, 'inner'],
		], self::mutationTuples($facts->getMutations()));

		$views = $facts->getViews();
		self::assertSame(['inner', 'late'], array_keys($views));
		self::assertSame(Certainty::MAYBE, $views['late']->getCertainty());
		self::assertSame(Certainty::MAYBE, $views['inner']->getCertainty());
		self::assertFalse($facts->hasOpenViewSet());
	}

	/** actionDefault() sends switched, unless the signal after it writes final. */
	public function testALaterWriteOverwritesTheView(): void
	{
		$facts = $this->walk()->factsFor(OverwriteOrderViewPresenter::class);
		$views = $facts->getViews();

		self::assertSame(['default', 'final', 'switched'], array_keys($views));

		$switchedSources = $views['switched']->getSources();
		self::assertCount(1, $switchedSources);
		self::assertInstanceOf(MutationFact::class, $switchedSources[0]);
		self::assertSame(MutationFact::KIND_SET_ACTION, $switchedSources[0]->getKind());
		self::assertSame(Certainty::MAYBE, $views['switched']->getCertainty());
		self::assertSame(Certainty::MAYBE, $views['final']->getCertainty());

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_ACTION, MutationFact::EFFECTIVE_YES, 12, 'alt'],
			[MutationFact::KIND_SET_ACTION, MutationFact::PHASE_ACTION, MutationFact::EFFECTIVE_YES, 13, 'switched'],
			[MutationFact::KIND_SET_ACTION, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 18, 'other'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 19, 'final'],
		], self::mutationTuples($facts->getMutations()));
	}

	public function testDynamicSetViewArgumentOpensTheViewSet(): void
	{
		$facts = $this->walk()->factsFor(DynamicViewPresenter::class);

		self::assertTrue($facts->hasOpenViewSet());
		self::assertSame(['default'], array_keys($facts->getViews()));

		$mutations = $facts->getMutations();
		self::assertCount(1, $mutations);
		self::assertSame(MutationFact::KIND_SET_VIEW, $mutations[0]->getKind());
		self::assertSame(MutationFact::PHASE_ACTION, $mutations[0]->getPhase());
		self::assertSame(MutationFact::EFFECTIVE_YES, $mutations[0]->getEffectiveness());
		self::assertNull($mutations[0]->getArgument());
	}

	public function testSetFilePhaseTaggingKeepsEveryPhaseEffectiveIncludingShutdown(): void
	{
		$facts = $this->walk()->factsFor(SetFilePhasePresenter::class);
		$dir = dirname($this->fileOf(SetFilePhasePresenter::class));

		$targets = $facts->getSetFileTargets();
		self::assertCount(2, $targets);
		self::assertSame(MutationFact::PHASE_BEFORE_RENDER, $targets[0]->getPhase());
		self::assertSame(MutationFact::EFFECTIVE_YES, $targets[0]->getEffectiveness());
		self::assertSame(MutationFact::PHASE_SHUTDOWN, $targets[1]->getPhase());
		// No too-late window for setFile: a shutdown-phase call still rewrites the rendered file.
		self::assertSame(MutationFact::EFFECTIVE_YES, $targets[1]->getEffectiveness());

		self::assertSame([
			[
				MutationFact::KIND_SET_FILE,
				MutationFact::PHASE_BEFORE_RENDER,
				MutationFact::EFFECTIVE_YES,
				13,
				$dir . '/phase-before.latte',
			],
			[
				MutationFact::KIND_SET_FILE,
				MutationFact::PHASE_SHUTDOWN,
				MutationFact::EFFECTIVE_YES,
				18,
				$dir . '/phase-shutdown.latte',
			],
		], self::mutationTuples($facts->getMutations()));

		self::assertSame([], $facts->getViews());

		// The file shutdown() sets is the one the response renders (SetFileParityTest).
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);
		$chosen = [];
		foreach ($discovery->getViewCandidates()[''] as $candidate) {
			$chosen[$candidate->getPath()] = $candidate->isChosen();
		}

		self::assertSame(['App/phase-before.latte' => false, 'App/phase-shutdown.latte' => true], $chosen);
	}

	public function testALocalAFunctionHandsItsClosureIsTypedInTheFunction(): void
	{
		$facts = $this->walk()->factsFor(EnclosingFunctionControl::class);

		self::assertSame(
			['label' => ['always' => true, 'type' => "'from the function'", 'reason' => null]],
			$facts->getRenderContexts()[0]->getVariables(),
		);
	}

	public function testALocalTheClosureOfTheFirstMethodOfALineCapturesIsTyped(): void
	{
		$facts = $this->walk()->factsFor(OneLineClosureControl::class);

		self::assertSame(
			['label' => ['always' => true, 'type' => "'captured'", 'reason' => null]],
			$facts->getRenderContexts()[0]->getVariables(),
		);
	}

	public function testAMethodReturningTheTemplateFileIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$facts = $this->walk(null, 'OneLineBodies')->factsFor(OneLinePathControl::class)->toArray();

		self::assertSame('OneLineBodies/own.latte', $facts['renderContexts'][0]['file']);
		self::assertSame(
			['' => [['path' => 'OneLineBodies/own.latte', 'exists' => true, 'chosen' => true, 'kind' => 'convention']]],
			$facts['discovery']['viewCandidates'] ?? null,
		);
	}

	public function testAMethodReturningTheParametersIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$facts = $this->walk(null, 'OneLineBodies')->factsFor(OneLineParametersControl::class);

		self::assertSame(
			['own' => ['always' => true, 'type' => '1', 'reason' => null]],
			$facts->getRenderContexts()[0]->getVariables(),
		);
	}

	public function testAStaticMethodCreatingItsClassIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$facts = $this->walk(null, 'OneLineBodies')->factsFor(OneLineFactoryControl::class);

		self::assertSame(['made'], array_keys($facts->getRenderContexts()[0]->getVariables()));
	}

	/**
	 * @requires PHP >= 8.0
	 */
	public function testAConstructorPromotingTheTemplateIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$openings = $this->walk(null, 'OneLineBodies')->factsFor(
			OneLinePromoted::class,
		)->toArray()['renderContexts'][0]['openings'];

		self::assertSame(
			[['type' => 'filter', 'reason' => 'replaced', 'method' => OneLinePromoted::class . '::__construct()']],
			array_slice($openings, 0, 1),
		);
	}

	public function testAFactoryWiringAFormCallbackIsReadFromItsOwnBodyOfALineHoldingAnotherOne(): void
	{
		$facts = $this->walk(null, 'OneLineBodies')->factsFor(OneLineWiringPresenter::class);

		self::assertSame(
			[[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 13, 'saved']],
			self::mutationTuples($facts->getMutations()),
		);
	}

	public function testAnEngineCreatedInAMethodOfALineHoldingAnotherOneQualifiesItsClass(): void
	{
		$facts = $this->walk(null, 'OneLineBodies')->factsFor(OneLineEngineRenderer::class)->toArray();

		self::assertSame('OneLineBodies/own.latte', $facts['renderContexts'][0]['file'] ?? null);
	}

	/**
	 * A form callback runs on some requests only; the closure the form factory stores also runs in the factory no
	 * lifecycle path calls.
	 */
	public function testFormCallbackMethodAndClosureAreSignalPhase(): void
	{
		$facts = $this->walk()->factsFor(FormCallbackViewPresenter::class);

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 16, 'closureSaved'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 24, 'saved'],
		], self::mutationTuples($facts->getMutations()));

		$views = $facts->getViews();
		self::assertSame(['closureSaved', 'saved'], array_keys($views));
		self::assertSame(Certainty::MAYBE, $views['closureSaved']->getCertainty());
		self::assertSame(Certainty::MAYBE, $views['saved']->getCertainty());
	}

	/**
	 * A view written in the constructor or an inject method has no effect, and the file an inject method sets is what
	 * every action renders.
	 */
	public function testTheConstructorAndInjectMethodsRunBeforeTheViewIsSet(): void
	{
		$facts = $this->walk()->factsFor(ConstructorViewPresenter::class);
		$dir = dirname($this->fileOf(ConstructorViewPresenter::class));

		self::assertSame(['default', 'edit'], array_keys($facts->getViews()));
		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_CONSTRUCT, MutationFact::EFFECTIVE_NO, 17, 'fromConstructor'],
			[MutationFact::KIND_SET_ACTION, MutationFact::PHASE_CONSTRUCT, MutationFact::EFFECTIVE_NO, 22, 'fromInject'],
			[
				MutationFact::KIND_SET_FILE,
				MutationFact::PHASE_CONSTRUCT,
				MutationFact::EFFECTIVE_YES,
				27,
				$dir . '/constructor-view.latte',
			],
		], self::mutationTuples($facts->getMutations()));

		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);
		foreach (['default', 'edit'] as $view) {
			$candidates = $discovery->getViewCandidates()[$view];
			self::assertCount(1, $candidates);
			self::assertSame('App/constructor-view.latte', $candidates[0]->getPath());
			self::assertTrue($candidates[0]->isChosen());
		}
	}

	public function testControlsHaveNoViewAxisAndGetRenderAndSignalSetFilePhases(): void
	{
		$facts = $this->walk()->factsFor(ControlSetFilePhaseFixture::class);

		self::assertSame([], $facts->getViews());
		self::assertFalse($facts->hasOpenViewSet());

		$targets = $facts->getSetFileTargets();
		self::assertCount(2, $targets);
		self::assertSame(MutationFact::PHASE_RENDER, $targets[0]->getPhase());
		self::assertSame(Certainty::HAPPENS, $targets[0]->getCertainty());
		// A signal handler runs on some requests only.
		self::assertSame(MutationFact::PHASE_SIGNAL, $targets[1]->getPhase());
		self::assertSame(Certainty::MAYBE, $targets[1]->getCertainty());

		$mutations = $facts->getMutations();
		self::assertCount(2, $mutations);
		foreach ($mutations as $mutation) {
			self::assertSame(MutationFact::KIND_SET_FILE, $mutation->getKind());
			self::assertSame(MutationFact::EFFECTIVE_YES, $mutation->getEffectiveness());
		}
	}

	/**
	 * Every action is traced on its own: the file a private helper sets is a candidate of the action calling it only.
	 */
	public function testAFileAHelperSetsBelongsToTheActionCallingIt(): void
	{
		$discovery = $this->walk()->factsFor(PrecisionNeverPresenter::class)->getDiscovery();
		self::assertNotNull($discovery);

		$linked = [];
		foreach ($discovery->getViewCandidates() as $view => $candidates) {
			$linked[$view] = [];
			foreach ($candidates as $candidate) {
				$linked[$view][] = basename($candidate->getPath());
			}
		}

		self::assertSame([
			'failed' => [],
			'noted' => ['noted.latte'],
			'override' => ['override.latte'],
			'stopped' => ['stopped.latte'],
			'vendor' => ['vendor.latte'],
		], $linked);
	}

	/**
	 * Each subclass renders the file a base createTemplate() names after the concrete class, or the shared one, with
	 * what the override assigns.
	 */
	public function testAFileNamedAfterTheClassIsWhatEachSubclassRenders(): void
	{
		foreach ([
			ProjectMenuControl::class => ['App/Menu/default.latte' => true, 'App/Menu/projectMenuControl.latte' => true],
			PlainMenuControl::class => ['App/Menu/default.latte' => true],
		] as $class => $expected) {
			$facts = $this->walk()->factsFor($class);
			$discovery = $facts->getDiscovery();
			self::assertNotNull($discovery);
			$chosen = [];
			foreach ($discovery->getViewCandidates()[''] as $candidate) {
				$chosen[$candidate->getPath()] = $candidate->isChosen();
			}

			ksort($chosen);
			self::assertSame($expected, $chosen, $class);
			self::assertCount(1, $facts->getRenderContexts());
			self::assertSame(['activeItem', 'items'], array_keys($facts->getRenderContexts()[0]->getVariables()));
		}
	}

	/**
	 * A template set to one file or another stays one path per file up to the render; past Flow::MAX_PARTITIONS files
	 * the paths join.
	 */
	public function testEachFileATemplateObjectIsSetToRendersWithWhatItsBranchAssigned(): void
	{
		$contexts = [];
		foreach ($this->walk()->factsFor(BranchFilesPresenter::class)->getRenderContexts() as $context) {
			$variables = [];
			foreach ($context->getVariables() as $name => $variable) {
				$variables[] = $name . ($variable['always'] ? '' : '?');
			}

			$contexts[] = $context->getLabel() . ' -> ' . ($context->getFile() ?? 'unknown') . ': '
				. implode(', ', $variables);
		}

		self::assertSame([
			"action 'many' of " . BranchFilesPresenter::class . ' -> unknown: ',
			"action 'many' of " . BranchFilesPresenter::class . ' -> unknown: '
				. 'only1?, only2?, only3?, only4?, only5?, only6?, only7?, only8?, only9?',
			"action 'read' of " . BranchFilesPresenter::class . ' -> App/branch-files/project.latte: lang, project',
			"action 'read' of " . BranchFilesPresenter::class . ' -> App/branch-files/scenario.latte: lang, scenario',
		], $contexts);
	}

	/**
	 * The callbacks a body of the class wires run in the signal step; an overridden body no path calls wires nothing.
	 */
	public function testTheCallbacksTheBodiesOfTheClassWireRunInTheSignalStep(): void
	{
		$facts = $this->walk()->factsFor(WiringPresenter::class);

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 16, 'base'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_SIGNAL, MutationFact::EFFECTIVE_YES, 26, 'kept'],
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_OUTSIDE, MutationFact::EFFECTIVE_MAYBE, 21, 'replaced'],
		], self::mutationTuples($facts->getMutations()));
		self::assertSame(['base', 'default', 'kept', 'replaced'], array_keys($facts->getViews()));
		self::assertSame([WiringPresenter::class . '::replacedSaved()'], $facts->getRenderTargetOpeners());
	}

	/** The template class and the control createTemplate() is given come only from the methods the trace runs. */
	public function testTheTemplateClassAndTheControlComeFromTheMethodsTheTraceRuns(): void
	{
		$dead = $this->walk()->factsFor(DeadOverrideControl::class);
		self::assertSame([], $dead->getTemplateClassCandidates());
		$templateClass = $dead->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());

		self::assertSame(
			PhpRenderFacts::CONTROL_SELF,
			$this->walk()->factsFor(GenericBaseControlDescendantFixture::class)->getCreateTemplateControl(),
		);
		self::assertSame(
			PhpRenderFacts::CONTROL_NONE,
			$this->walk()->factsFor(ProjectMenuControl::class)->getCreateTemplateControl(),
		);
	}

	/**
	 * An action changeAction() writes in startup() decides the action method; checkRequirements() runs per class and
	 * called method; switch() elsewhere fails.
	 */
	public function testAnActionWrittenBeforeTheActionStepDecidesTheActionMethod(): void
	{
		$contexts = [];
		foreach ($this->walk()->factsFor(ChangeActionPresenter::class)->getRenderContexts() as $context) {
			$contexts[] = $context->getLabel() . ' -> ' . ($context->getView() ?? '') . ': '
				. implode(', ', array_keys($context->getVariables()));
		}

		sort($contexts);
		self::assertSame([
			"action 'default' of " . ChangeActionPresenter::class . " (view 'edit') -> edit: checked, fromEdit",
			"action 'default' of " . ChangeActionPresenter::class . ' -> default: checked, fromDefault',
			"action 'edit' of " . ChangeActionPresenter::class . ' -> edit: checked, fromEdit',
		], $contexts);
	}

	/**
	 * A file set after the redirect of a running method stays a chosen candidate of the action's view, and no path
	 * renders it.
	 */
	public function testAFileSetWhereNoPathReachesStaysLinkedAndUnrendered(): void
	{
		$facts = $this->walk()->factsFor(UnreachableFilePresenter::class);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		$chosen = [];
		foreach ($discovery->getViewCandidates()['gone'] as $candidate) {
			$chosen[basename($candidate->getPath())] = $candidate->isChosen();
		}

		self::assertTrue($chosen['unreachable-file.latte']);
		self::assertTrue(RenderContextSelection::isUnrendered(
			$facts,
			CandidatePath::KIND_SET_FILE,
			'gone',
			'App/unreachable-file.latte',
		));
	}

	/**
	 * An abstract presenter runs the path of an action nothing names as a concrete one does, and a redirect lowers
	 * nothing the sending paths register.
	 */
	public function testAnAbstractPresenterRunsThePathOfAnActionNothingNamesAsAConcreteOneDoes(): void
	{
		$described = [];
		foreach ([AbstractActionlessHooksPresenter::class, ConcreteActionlessHooksPresenter::class] as $class) {
			$assignments = [];
			foreach ($this->walk()->factsFor($class)->getAssignments() as $name => $assignment) {
				$assignments[$name] = $assignment->getCertainty();
			}

			ksort($assignments);
			$described[] = $assignments;
		}

		self::assertSame(
			[['shared' => Certainty::HAPPENS, 'started' => Certainty::HAPPENS]],
			array_values(array_unique($described, SORT_REGULAR)),
		);
	}

	public function testNonLifecycleReachableSetFileFallsToOutsidePhaseAndStaysEffective(): void
	{
		$facts = $this->walk()->factsFor(SetFileConventionPresenter::class);
		$targets = $facts->getSetFileTargets();

		self::assertCount(1, $targets);
		self::assertSame(MutationFact::PHASE_OUTSIDE, $targets[0]->getPhase());
		self::assertSame(MutationFact::EFFECTIVE_YES, $targets[0]->getEffectiveness());
	}

	/**
	 * @param list<MutationFact> $mutations
	 * @return list<array{0: string, 1: string, 2: string, 3: int, 4: string|null}>
	 */
	private static function mutationTuples(array $mutations): array
	{
		return array_map(
			static fn (MutationFact $mutation): array => [
				$mutation->getKind(),
				$mutation->getPhase(),
				$mutation->getEffectiveness(),
				$mutation->getLine(),
				$mutation->getArgument(),
			],
			$mutations,
		);
	}

	/**
	 * @param class-string $entryClassName
	 * @param class-string $declaringClassName
	 */
	private function invokeIsTrustedCreateTemplateCall(
		StaticCall $call,
		string $entryClassName,
		string $declaringClassName
	): bool
	{
		$reflectionProvider = self::createReflectionProvider();

		/** @var bool $result */
		$result = $this->recognizer()->isTrustedCreateTemplateCall(
			$call,
			$reflectionProvider->getClass($entryClassName),
			$reflectionProvider->getClass($declaringClassName),
		);

		return $result;
	}

	/**
	 * @param class-string $entryClassName
	 * @param class-string $declaringClassName
	 */
	private function invokeIsTemplateOrigin(
		StaticCall $call,
		string $entryClassName,
		string $declaringClassName
	): bool
	{
		$reflectionProvider = self::createReflectionProvider();

		/** @var bool $result */
		$result = $this->recognizer()->isTemplateOrigin(
			$call,
			$reflectionProvider->getClass($entryClassName),
			$reflectionProvider->getClass($declaringClassName),
		);

		return $result;
	}

	/**
	 * @param MethodCall|StaticCall $call
	 * @param class-string $entryClassName
	 * @param class-string $declaringClassName
	 */
	private function invokeResolveCallReceiverClass(
		$call,
		string $entryClassName,
		string $declaringClassName
	): ?ClassReflection
	{
		$reflectionProvider = self::createReflectionProvider();

		/** @var ClassReflection|null $result */
		$result = (new CallResolver())->receiverClass(
			$call,
			$reflectionProvider->getClass($entryClassName),
			$reflectionProvider->getClass($declaringClassName),
		);

		return $result;
	}

	/**
	 * @param class-string $className
	 */
	private function fileOf(string $className): string
	{
		$file = (new ReflectionClass($className))->getFileName();
		self::assertNotFalse($file);

		return $file;
	}

}
