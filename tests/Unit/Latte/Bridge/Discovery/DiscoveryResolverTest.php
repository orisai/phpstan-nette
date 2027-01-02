<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryFact;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\TemplateDirectoryListing;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use OriPhpstan\Nette\Support\PropertyDefaults;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\NestedTrait\NestedConventionControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\NestedTrait\NestedConventionInnerTrait;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CreationMenu\CreationMenuOverrideControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\CreationMenu\CreationMenuPlainControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryDynamicLayoutPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryDynamicReturnControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryFallbackDerivedControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryFallbackMissingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryFallbackSharedControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryFileViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryFlatPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryInheritedBasePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryInheritedChildPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryInheritedParentPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryLayoutsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryLegacyPathControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryLocatorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryMethodlessPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryOverwrittenFileControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryPropertyNameControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryPropertyNameNullControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileBeforeRenderPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileConditionalPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoverySetFileOpaquePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryStaticReturnBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryStaticReturnControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryStaticReturnTraitControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryTemplatesPathControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryTwoTemplateControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnassignedPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryVendorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureFallbackControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureFallbackMissingControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureLegacyPathControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixturePresenterTemplateLocator;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixturePropertyNameControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixtureTemplatesPathControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\HeirModule\DiscoveryInheritedHeirPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\StaticReturn\StaticReturnTemplateFile;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SubModule\DiscoveryDeepPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\UnrelatedServiceFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges\DiscoveryRenderedElsewherePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths\DiscoveryLegacyComputedControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths\DiscoveryLegacyConstructedControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\LegacyPaths\DiscoveryLegacyNamedControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Presentation\Admin\Listing\ListingPresenter;
use function array_keys;
use function array_map;
use function dirname;
use function realpath;

/**
 * @phpstan-import-type SetFileEntry from DiscoveryResolver
 */
final class DiscoveryResolverTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const MappingLoaderFile = __DIR__ . '/../Fixtures/presenter-mapping-container-loader.php';

	private const NamedLegacyFormulas = [
		FixtureLegacyPathControlBase::class => ['formula' => 'dirname-lcfirst', 'nameProperty' => 'file'],
	];

	private const AssignedFormulas = [
		FixturePresenterTemplateLocator::class => 'samedir-single',
		FixtureLegacyPathControlBase::class => 'dirname-lcfirst',
		FixtureTemplatesPathControlBase::class => 'dirname-templates-lcfirst',
		FixtureFallbackControlBase::class => [
			'formula' => 'dirname-templates-lcfirst-fallback',
			'sharedFallback' => '@fixtureShared.latte',
		],
		FixtureFallbackMissingControlBase::class => [
			'formula' => 'dirname-templates-lcfirst-fallback',
			'sharedFallback' => '@fixtureMissing.latte',
		],
		FixturePropertyNameControlBase::class => [
			'formula' => 'dirname-property-lcfirst',
			'nameProperty' => 'layout',
		],
	];

	public function testVendorTwoCandidateProducesMappingDrivenPerViewCandidates(): void
	{
		$discovery = $this->discoveryFor(DiscoveryVendorPresenter::class);

		self::assertSame(['default', 'detail'], array_keys($discovery->getViewCandidates()));
		self::assertSame(
			[
				['App/templates/DiscoveryVendor/default.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryVendor.default.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['default']),
		);
		self::assertSame(
			[
				['App/templates/DiscoveryVendor/detail.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryVendor.detail.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['detail']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testVendorLayoutWalkAscendsDirectoriesPerModuleDepth(): void
	{
		$discovery = $this->discoveryFor(DiscoveryVendorPresenter::class);

		self::assertSame(
			[
				['App/templates/DiscoveryVendor/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/DiscoveryVendor.@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
			],
			self::tuples($discovery->getLayoutCandidates()),
		);
	}

	/** The default layout and each layout a traced setLayout() names, every one walked on its own; false names none. */
	public function testALayoutTheCodeSetsIsACandidateBesideTheDefaultOne(): void
	{
		$discovery = $this->discoveryFor(DiscoveryLayoutsPresenter::class);

		self::assertSame(
			[
				['App/templates/DiscoveryLayouts/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/DiscoveryLayouts.@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/DiscoveryLayouts/@fixtureShared.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/DiscoveryLayouts.@fixtureShared.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/@fixtureShared.latte', true, true, CandidatePath::KIND_LAYOUT],
				['templates/@fixtureShared.latte', false, false, CandidatePath::KIND_LAYOUT],
			],
			self::tuples($discovery->getLayoutCandidates()),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testADynamicLayoutIsAnOpaqueHole(): void
	{
		$discovery = $this->discoveryFor(DiscoveryDynamicLayoutPresenter::class);

		self::assertSame(
			[['reason' => DiscoveryResolver::DYNAMIC_LAYOUT_REASON, 'line' => null]],
			$discovery->getOpaques(),
		);
	}

	public function testDirnameAscentBranchAndDeepModuleLayoutWalk(): void
	{
		$discovery = $this->discoveryFor(DiscoveryDeepPresenter::class);

		// App/SubModule has no templates/ subdir, so the vendor formula ascends to App/.
		self::assertSame(
			[
				['App/templates/DiscoveryDeep/detail.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryDeep.detail.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['detail']),
		);

		// Two module parts (Fixture:Sub) walk one directory higher than a single-part module,
		// escaping the project root into an absolute path.
		self::assertSame(
			[
				['App/templates/DiscoveryDeep/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/DiscoveryDeep.@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['App/templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				['templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
				[dirname(self::fixturesRoot()) . '/templates/@layout.latte', false, false, CandidatePath::KIND_LAYOUT],
			],
			self::tuples($discovery->getLayoutCandidates()),
		);
	}

	public function testSamedirSingleAssignedByTraitIdentityProducesSingleCandidate(): void
	{
		$discovery = $this->discoveryFor(DiscoveryLocatorPresenter::class);

		self::assertSame(
			[
				['App/DiscoveryLocator.default.latte', true, true, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['default']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testTraitDeclaredOverrideResolvesToTheTraitIdentityNotTheUsingClass(): void
	{
		// Assigning by the using class must NOT match: the resolved identity is the trait's FQCN.
		$discovery = $this->discoveryFor(
			DiscoveryLocatorPresenter::class,
			self::MappingLoaderFile,
			[DiscoveryLocatorPresenter::class => 'samedir-single'],
		);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString(FixturePresenterTemplateLocator::class, $discovery->getOpaques()[0]['reason']);
	}

	public function testDirnameLcfirstConventionOnControlDescendant(): void
	{
		$discovery = $this->discoveryFor(DiscoveryLegacyPathControl::class);

		self::assertSame(
			[
				'' => [
					['App/discoveryLegacyPathControl.latte', false, true, CandidatePath::KIND_CONVENTION],
				],
			],
			['' => self::tuples($discovery->getViewCandidates()[''])],
		);
		self::assertSame([], $discovery->getLayoutCandidates());
		self::assertSame([], $discovery->getOpaques());
	}

	/**
	 * @dataProvider provideNamedByTheProperty
	 */
	public function testDirnameLcfirstNamesTheTemplateByItsNameProperty(string $class, string $path): void
	{
		$discovery = $this->discoveryFor(
			$class,
			self::MappingLoaderFile,
			self::NamedLegacyFormulas,
			['App', 'LegacyPaths'],
		);

		self::assertSame(
			[[$path, false, true, CandidatePath::KIND_CONVENTION]],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideNamedByTheProperty(): iterable
	{
		yield 'no default: the class name' => [DiscoveryLegacyPathControl::class, 'App/discoveryLegacyPathControl.latte'];
		yield 'the default of the rendered class' => [DiscoveryLegacyNamedControl::class, 'LegacyPaths/shared.latte'];
		yield 'a literal the constructor assigns' => [DiscoveryLegacyConstructedControl::class, 'LegacyPaths/built.latte'];
	}

	public function testANamePropertyTheConstructorAssignsNoLiteralYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryLegacyComputedControl::class,
			self::MappingLoaderFile,
			self::NamedLegacyFormulas,
			['App', 'LegacyPaths'],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('no string literal in the constructor', $discovery->getOpaques()[0]['reason']);
	}

	public function testDirnameTemplatesLcfirstConventionOnControlDescendant(): void
	{
		$discovery = $this->discoveryFor(DiscoveryTemplatesPathControl::class);

		self::assertSame(
			[
				['App/templates/discoveryTemplatesPathControl.latte', false, true, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	public function testFallbackFormulaChoosesTheSharedFallbackWhenTheDerivedPathIsMissing(): void
	{
		$discovery = $this->discoveryFor(DiscoveryFallbackSharedControl::class);

		self::assertSame(
			[
				['App/templates/discoveryFallbackSharedControl.latte', false, false, CandidatePath::KIND_CONVENTION],
				['App/templates/@fixtureShared.latte', true, true, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());

		$root = self::fixturesRoot();
		self::assertSame(
			[
				[
					'path' => $root . '/App/templates/@fixtureShared.latte',
					'kind' => DiscoveryFact::PROBE_FILE,
					'result' => true,
				],
				[
					'path' => $root . '/App/templates/discoveryFallbackSharedControl.latte',
					'kind' => DiscoveryFact::PROBE_FILE,
					'result' => false,
				],
			],
			$discovery->getExistenceSet(),
		);
	}

	public function testFallbackFormulaChoosesTheDerivedPathWhenItExists(): void
	{
		$discovery = $this->discoveryFor(DiscoveryFallbackDerivedControl::class);

		self::assertSame(
			[
				['App/templates/discoveryFallbackDerivedControl.latte', true, true, CandidatePath::KIND_CONVENTION],
				['App/templates/@fixtureShared.latte', true, false, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	public function testFallbackFormulaDefaultsToTheDerivedPathWhenNeitherExists(): void
	{
		$discovery = $this->discoveryFor(DiscoveryFallbackMissingControl::class);

		self::assertSame(
			[
				['App/templates/discoveryFallbackMissingControl.latte', false, true, CandidatePath::KIND_CONVENTION],
				['App/templates/@fixtureMissing.latte', false, false, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	public function testFallbackFormulaAssignedWithoutASharedFallbackYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryFallbackSharedControl::class,
			self::MappingLoaderFile,
			[FixtureFallbackControlBase::class => 'dirname-templates-lcfirst-fallback'],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('sharedFallback', $discovery->getOpaques()[0]['reason']);
	}

	public function testSharedFallbackOnANonFallbackFormulaYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryTemplatesPathControl::class,
			self::MappingLoaderFile,
			[
				FixtureTemplatesPathControlBase::class => [
					'formula' => 'dirname-templates-lcfirst',
					'sharedFallback' => '@fixtureShared.latte',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('does not take a sharedFallback', $discovery->getOpaques()[0]['reason']);
	}

	public function testDirnamePropertyLcfirstNamesTheTemplateAfterThePropertyDefault(): void
	{
		$discovery = $this->discoveryFor(DiscoveryPropertyNameControl::class);

		self::assertSame(
			[
				['App/default.latte', false, true, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	/** The entry class overrides the inherited name default to null while the base declares the convention method. */
	public function testTheNamePropertyIsResolvedOffTheEntryClassNotTheDeclaringOne(): void
	{
		$discovery = $this->discoveryFor(DiscoveryPropertyNameNullControl::class);

		self::assertSame(
			[
				['App/app.latte', false, true, CandidatePath::KIND_CONVENTION],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testANamePropertyAbsentFromTheEntryClassYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryPropertyNameControl::class,
			self::MappingLoaderFile,
			[
				FixturePropertyNameControlBase::class => [
					'formula' => 'dirname-property-lcfirst',
					'nameProperty' => 'noSuchLayout',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('noSuchLayout', $discovery->getOpaques()[0]['reason']);
	}

	/**
	 * A typed property without a default reads as null through BetterReflection, indistinguishable from an explicit
	 * null default.
	 */
	public function testANamePropertyDeclaredWithoutADefaultValueYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryPropertyNameControl::class,
			self::MappingLoaderFile,
			[
				FixturePropertyNameControlBase::class => [
					'formula' => 'dirname-property-lcfirst',
					'nameProperty' => 'layoutFile',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString(
			'is declared without a default value',
			$discovery->getOpaques()[0]['reason'],
		);
	}

	public function testANamePropertyWhoseDefaultIsNeitherStringNorNullYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryPropertyNameControl::class,
			self::MappingLoaderFile,
			[
				FixturePropertyNameControlBase::class => [
					'formula' => 'dirname-property-lcfirst',
					'nameProperty' => 'layoutNames',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString(
			'neither a string nor null',
			$discovery->getOpaques()[0]['reason'],
		);
	}

	public function testANamePropertyOnAFormulaThatDoesNotTakeOneYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryTemplatesPathControl::class,
			self::MappingLoaderFile,
			[
				FixtureTemplatesPathControlBase::class => [
					'formula' => 'dirname-templates-lcfirst',
					'nameProperty' => 'file',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('does not take a nameProperty', $discovery->getOpaques()[0]['reason']);
	}

	public function testANamePropertyOnAViewChannelFormulaYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryLocatorPresenter::class,
			self::MappingLoaderFile,
			[
				FixturePresenterTemplateLocator::class => [
					'formula' => 'samedir-single',
					'nameProperty' => 'layout',
				],
			],
		);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('does not take a nameProperty', $discovery->getOpaques()[0]['reason']);
	}

	public function testThePropertyFormulaAssignedWithoutANamePropertyYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryPropertyNameControl::class,
			self::MappingLoaderFile,
			[FixturePropertyNameControlBase::class => 'dirname-property-lcfirst'],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('requires a nameProperty', $discovery->getOpaques()[0]['reason']);
	}

	public function testAnUnknownAssignmentKeyStillFailsLoudly(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryPropertyNameControl::class,
			self::MappingLoaderFile,
			[
				FixturePropertyNameControlBase::class => [
					'formula' => 'dirname-property-lcfirst',
					'namedProperty' => 'layout',
				],
			],
		);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('invalid discovery formula assignment', $discovery->getOpaques()[0]['reason']);
	}

	/**
	 * A convention method returning a single static path names the template per concrete class; __DIR__ is the
	 * implementing method's directory.
	 */
	public function testStaticReturnOfTheConventionMethodResolvesPerConcreteClass(): void
	{
		$discovery = $this->discoveryFor(DiscoveryStaticReturnControl::class);

		self::assertSame(
			[['App/discoveryStaticReturn.latte', true, true, CandidatePath::KIND_CONVENTION]],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testStaticReturnImplementedByATraitResolvesAgainstTheTraitsDirectory(): void
	{
		$facts = $this->walk(self::MappingLoaderFile, self::AssignedFormulas)
			->factsFor(DiscoveryStaticReturnTraitControl::class);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		self::assertSame(
			[['App/StaticReturn/staticReturnTrait.latte', true, true, CandidatePath::KIND_CONVENTION]],
			self::tuples($discovery->getViewCandidates()['']),
		);
		self::assertSame([], $discovery->getOpaques());
		self::assertContains(
			(new ReflectionClass(StaticReturnTemplateFile::class))->getFileName(),
			$facts->getReadSet(),
		);
	}

	public function testDynamicReturnOfTheConventionMethodStaysOpaque(): void
	{
		$discovery = $this->discoveryFor(DiscoveryDynamicReturnControl::class);

		self::assertSame(['' => []], $discovery->getViewCandidates());
		self::assertSame(
			[
				[
					'reason' => 'convention method getFormTemplateFile declared by '
						. DiscoveryDynamicReturnControl::class . ' has no assigned discovery formula',
					'line' => 12,
				],
			],
			$discovery->getOpaques(),
		);
	}

	/** The abstract base never runs: each concrete subclass resolves its own implementation. */
	public function testAbstractConventionMethodOfAnAbstractClassIsAnAbstractHole(): void
	{
		$discovery = $this->discoveryFor(DiscoveryStaticReturnBase::class);

		self::assertSame(
			[
				[
					'reason' => DiscoveryResolver::ABSTRACT_CONVENTION_REASON . 'getFormTemplateFile on '
						. DiscoveryStaticReturnBase::class,
					'line' => 12,
				],
			],
			$discovery->getOpaques(),
		);
	}

	public function testUnassignedOverrideYieldsOpaqueWithoutFormulaCandidates(): void
	{
		$discovery = $this->discoveryFor(DiscoveryUnassignedPresenter::class);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString(DiscoveryUnassignedPresenter::class, $discovery->getOpaques()[0]['reason']);
		self::assertNull($discovery->getOpaques()[0]['line']);

		// The layout channel is independently vendor-declared, so it stays resolved.
		self::assertCount(4, $discovery->getLayoutCandidates());
	}

	public function testUnknownFormulaNameYieldsOpaque(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryLocatorPresenter::class,
			self::MappingLoaderFile,
			[FixturePresenterTemplateLocator::class => 'no-such-formula'],
		);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString('no-such-formula', $discovery->getOpaques()[0]['reason']);
	}

	public function testUnmappedPresenterIsOpaqueNeverGuessed(): void
	{
		$discovery = $this->discoveryFor(DiscoveryVendorPresenter::class, null);

		self::assertSame(['default' => [], 'detail' => []], $discovery->getViewCandidates());
		self::assertSame([], $discovery->getLayoutCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertStringContainsString(DiscoveryVendorPresenter::class, $discovery->getOpaques()[0]['reason']);
		self::assertSame([], $discovery->getExistenceSet());
	}

	/** A double star is the default mapping of nette/application 3.3. */
	public function testAPresenterMappedByADoubleStarFindsItsTemplates(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '>=3.2.3');
		$discovery = $this->discoveryFor(
			ListingPresenter::class,
			__DIR__ . '/../Fixtures/double-star-mapping-container-loader.php',
			self::AssignedFormulas,
			['Presentation'],
		);

		self::assertSame([], $discovery->getOpaques());
		$existing = [];
		foreach ($discovery->getViewCandidates()['default'] as $candidate) {
			if ($candidate->isChosen()) {
				$existing[] = $candidate->getPath();
			}
		}

		self::assertSame(['Presentation/Admin/Listing/default.latte'], $existing);
	}

	public function testALoaderReturningABareContainerResolvesTheSameMapping(): void
	{
		self::assertEquals(
			$this->discoveryFor(DiscoverySetFileActionPresenter::class),
			$this->discoveryFor(
				DiscoverySetFileActionPresenter::class,
				__DIR__ . '/../Fixtures/presenter-mapping-bare-container-loader.php',
			),
		);
	}

	public function testEffectiveActionSetFileSuppressesFormulaCandidatesForThatViewOnly(): void
	{
		$discovery = $this->discoveryFor(DiscoverySetFileActionPresenter::class);

		self::assertSame(
			[
				['App/custom-foo.latte', false, true, CandidatePath::KIND_SET_FILE],
			],
			self::tuples($discovery->getViewCandidates()['foo']),
		);
		self::assertSame(
			[
				['App/templates/DiscoverySetFileAction/bar.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoverySetFileAction.bar.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['bar']),
		);
	}

	/** The resolver chooses what the trace says a path renders (LifecycleSiteFacts), whatever the step or line. */
	public function testAnEntryIsChosenWhereTheTraceSaysAPathRendersIt(): void
	{
		$candidates = $this->resolveControlEntries([
			self::controlSetFileEntry('discoveryTwoTemplatePrimary.latte', 20, 'render', false),
			self::controlSetFileEntry('discoveryTwoTemplateTable.latte', 10, 'render', true),
		]);

		self::assertSame(
			[
				['App/discoveryTwoTemplatePrimary.latte', true, false, CandidatePath::KIND_SET_FILE],
				['App/discoveryTwoTemplateTable.latte', true, true, CandidatePath::KIND_SET_FILE],
			],
			self::tuples($candidates),
		);
	}

	/**
	 * Each render method renders the file its last write before the render sets: one every path overwrites is not
	 * chosen, one a branch keeps is.
	 */
	public function testTheWalkChoosesTheFileEachRenderOfAControlRenders(): void
	{
		$discovery = $this->discoveryFor(DiscoveryOverwrittenFileControl::class);

		self::assertSame(
			[
				['App/discoveryOverwritten.latte', true, false, CandidatePath::KIND_SET_FILE],
				['App/discoveryTwoTemplateTable.latte', true, true, CandidatePath::KIND_SET_FILE],
				['App/discoveryTwoTemplatePrimary.latte', true, true, CandidatePath::KIND_SET_FILE],
				['App/discoveryBranch.latte', true, true, CandidatePath::KIND_SET_FILE],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	/**
	 * A file an action overwrites is chosen where a path of its own view renders it, a literal alternative included, never
	 * where another view's path does.
	 */
	public function testAnOverwrittenFileIsChosenOnlyWhereAPathOfItsViewRendersIt(): void
	{
		$discovery = $this->discoveryFor(
			DiscoveryRenderedElsewherePresenter::class,
			self::MappingLoaderFile,
			self::AssignedFormulas,
			['Edges'],
		);

		$tuples = [];
		foreach ($discovery->getViewCandidates() as $view => $candidates) {
			$tuples[$view] = self::tuples($candidates);
		}

		self::assertSame(
			[
				'alternative' => [
					['App/discoveryBranch.latte', true, true, CandidatePath::KIND_SET_FILE],
					['App/discoveryTwoTemplatePrimary.latte', true, true, CandidatePath::KIND_SET_FILE],
				],
				'default' => [
					['App/discoveryOverwritten.latte', true, false, CandidatePath::KIND_SET_FILE],
					['App/discoveryTwoTemplateTable.latte', true, true, CandidatePath::KIND_SET_FILE],
				],
				'other' => [
					['App/discoveryOverwritten.latte', true, true, CandidatePath::KIND_SET_FILE],
				],
			],
			$tuples,
		);
	}

	/**
	 * A file createTemplate() sets is chosen where the creation keeps it: each branch of the parent's, none the
	 * override replaces.
	 */
	public function testAFileCreateTemplateSetsIsChosenWhereTheCreationKeepsIt(): void
	{
		$tuples = [];
		foreach ([CreationMenuPlainControl::class, CreationMenuOverrideControl::class] as $class) {
			$tuples[] = self::tuples($this->discoveryFor($class)->getViewCandidates()['']);
		}

		self::assertSame(
			[
				[
					['App/CreationMenu/menuSpecial.latte', true, true, CandidatePath::KIND_SET_FILE],
					['App/CreationMenu/menuDefault.latte', true, true, CandidatePath::KIND_SET_FILE],
				],
				[
					['App/CreationMenu/menuSpecial.latte', true, false, CandidatePath::KIND_SET_FILE],
					['App/CreationMenu/menuDefault.latte', true, false, CandidatePath::KIND_SET_FILE],
					['App/CreationMenu/menuOverride.latte', true, true, CandidatePath::KIND_SET_FILE],
				],
			],
			$tuples,
		);
	}

	public function testTheWalkChoosesEveryRenderMethodsTemplateOfAControl(): void
	{
		$discovery = $this->discoveryFor(DiscoveryTwoTemplateControl::class);

		self::assertSame(
			[
				['App/discoveryTwoTemplatePrimary.latte', true, true, CandidatePath::KIND_SET_FILE],
				['App/discoveryTwoTemplateTable.latte', true, true, CandidatePath::KIND_SET_FILE],
			],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	public function testEffectiveBeforeRenderSetFileSuppressesClassWideButNotLayout(): void
	{
		$discovery = $this->discoveryFor(DiscoverySetFileBeforeRenderPresenter::class);

		self::assertSame(
			[
				['App/custom-shared.latte', false, true, CandidatePath::KIND_SET_FILE],
			],
			self::tuples($discovery->getViewCandidates()['default']),
		);
		self::assertCount(4, $discovery->getLayoutCandidates());
	}

	/** A conditional setFile() is what the paths running it render, the formula what the others render. */
	public function testConditionalSetFileIsChosenBesideTheFormulaCandidates(): void
	{
		$discovery = $this->discoveryFor(DiscoverySetFileConditionalPresenter::class);

		self::assertSame(
			[
				['App/custom-conditional.latte', false, true, CandidatePath::KIND_SET_FILE],
				['App/templates/DiscoverySetFileConditional/foo.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoverySetFileConditional.foo.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['foo']),
		);
	}

	public function testOpaqueSetFileSuppressesFormulaAndRecordsOpaque(): void
	{
		$discovery = $this->discoveryFor(DiscoverySetFileOpaquePresenter::class);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertCount(1, $discovery->getOpaques());
		self::assertNotNull($discovery->getOpaques()[0]['line']);
	}

	public function testTemplateFilesSeedViewsWithoutAnyDispatchMethod(): void
	{
		$discovery = $this->discoveryFor(DiscoveryMethodlessPresenter::class);

		self::assertSame(['add'], array_keys($discovery->getViewCandidates()));
		self::assertSame(
			[
				['App/templates/DiscoveryMethodless/add.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryMethodless.add.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['add']),
		);
		self::assertSame([], $discovery->getOpaques());
	}

	public function testFileDerivedViewsUnionWithMethodDerivedOnesAndObeyTheVendorViewGrammar(): void
	{
		$discovery = $this->discoveryFor(DiscoveryFileViewPresenter::class);

		// 'default' is method-derived, '404' and 'extra' are file-derived; '@layout.latte' and
		// 'not-a-view.latte' are no view names the vendor would ever dispatch to. The numeric view
		// arrives as an INT array key (PHP's own coercion) - DiscoveryRecords casts it back before
		// the store, whose record validator takes a string or null view only.
		self::assertSame([404, 'default', 'extra'], array_keys($discovery->getViewCandidates()));
		self::assertSame(
			[
				['App/templates/DiscoveryFileView/404.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryFileView.404.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['404']),
		);
		self::assertSame(
			[
				['App/templates/DiscoveryFileView/extra.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryFileView.extra.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['extra']),
		);
	}

	public function testTheFlatSecondCandidateDirectoryIsEnumeratedToo(): void
	{
		$discovery = $this->discoveryFor(DiscoveryFlatPresenter::class);

		self::assertSame(['detail'], array_keys($discovery->getViewCandidates()));
		self::assertSame(
			[
				['App/templates/DiscoveryFlat/detail.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryFlat.detail.latte', true, true, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['detail']),
		);
	}

	public function testSamedirSingleFormulaIsInvertedByItsOwnPathAlgebra(): void
	{
		$discovery = $this->discoveryFor(DiscoveryLocatorPresenter::class);

		self::assertSame(['default', 'extra'], array_keys($discovery->getViewCandidates()));
		self::assertSame(
			[
				['App/DiscoveryLocator.extra.latte', true, true, CandidatePath::KIND_FORMULA],
			],
			self::tuples($discovery->getViewCandidates()['extra']),
		);
	}

	public function testAProvenClassWideSetFileKeepsFileEvidenceOutOfTheViewSet(): void
	{
		// templates/DiscoverySetFileBeforeRender/other.latte exists, but beforeRender() overwrites
		// the template file for EVERY view before it is resolved - the formula's own output never
		// reaches the renderer, so a file sitting at its path proves nothing.
		$discovery = $this->discoveryFor(DiscoverySetFileBeforeRenderPresenter::class);

		self::assertSame(['default'], array_keys($discovery->getViewCandidates()));
	}

	public function testInheritedRenderHookResolvesInTheConcreteChildsOwnDirectoryAndName(): void
	{
		$child = $this->discoveryFor(DiscoveryInheritedChildPresenter::class);

		self::assertSame(
			[
				['App/templates/DiscoveryInheritedChild/shared.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryInheritedChild.shared.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($child->getViewCandidates()['shared']),
		);

		// The abstract declarer resolves for its OWN name, and nothing exists there: the child's
		// template is never attributed to the class that declares the hook.
		$base = $this->discoveryFor(DiscoveryInheritedBasePresenter::class);

		self::assertSame(
			[
				['App/templates/DiscoveryInheritedBase/shared.latte', false, false, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryInheritedBase.shared.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($base->getViewCandidates()['shared']),
		);
	}

	public function testANonAbstractDeclarerAndItsHeirEachResolveAnIndependentCandidateSet(): void
	{
		$parent = $this->discoveryFor(DiscoveryInheritedParentPresenter::class);

		self::assertSame(
			[
				['App/templates/DiscoveryInheritedParent/shared.latte', true, true, CandidatePath::KIND_FORMULA],
				['App/templates/DiscoveryInheritedParent.shared.latte', false, false, CandidatePath::KIND_FORMULA],
			],
			self::tuples($parent->getViewCandidates()['shared']),
		);

		// Same single declaring method, another directory AND another presenter segment.
		$heir = $this->discoveryFor(DiscoveryInheritedHeirPresenter::class);

		self::assertSame(
			[
				[
					'App/HeirModule/templates/DiscoveryInheritedHeir/shared.latte',
					true,
					true,
					CandidatePath::KIND_FORMULA,
				],
				[
					'App/HeirModule/templates/DiscoveryInheritedHeir.shared.latte',
					false,
					false,
					CandidatePath::KIND_FORMULA,
				],
			],
			self::tuples($heir->getViewCandidates()['shared']),
		);
	}

	public function testEveryProbeIsRecordedInTheExistenceSet(): void
	{
		$discovery = $this->discoveryFor(DiscoveryVendorPresenter::class);

		$root = self::fixturesRoot();
		$file = DiscoveryFact::PROBE_FILE;
		$listing = DiscoveryFact::PROBE_LISTING;
		self::assertSame(
			[
				['path' => $root . '/App/templates', 'kind' => DiscoveryFact::PROBE_DIR, 'result' => true],
				[
					'path' => $root . '/App/templates',
					'kind' => $listing,
					'result' => TemplateDirectoryListing::digest($root . '/App/templates'),
				],
				['path' => $root . '/App/templates/@layout.latte', 'kind' => $file, 'result' => false],
				[
					'path' => $root . '/App/templates/DiscoveryVendor',
					'kind' => $listing,
					'result' => TemplateDirectoryListing::digest($root . '/App/templates/DiscoveryVendor'),
				],
				['path' => $root . '/App/templates/DiscoveryVendor.@layout.latte', 'kind' => $file, 'result' => false],
				['path' => $root . '/App/templates/DiscoveryVendor.default.latte', 'kind' => $file, 'result' => false],
				['path' => $root . '/App/templates/DiscoveryVendor.detail.latte', 'kind' => $file, 'result' => false],
				['path' => $root . '/App/templates/DiscoveryVendor/@layout.latte', 'kind' => $file, 'result' => false],
				['path' => $root . '/App/templates/DiscoveryVendor/default.latte', 'kind' => $file, 'result' => true],
				['path' => $root . '/App/templates/DiscoveryVendor/detail.latte', 'kind' => $file, 'result' => false],
				['path' => $root . '/templates/@layout.latte', 'kind' => $file, 'result' => false],
			],
			$discovery->getExistenceSet(),
		);
	}

	/**
	 * @return iterable<string, array{string|null, array<string, string|array<string, string>>, string}>
	 */
	public static function provideOpaqueConventions(): iterable
	{
		yield 'method not statically named' => [null, [], 'convention setFile argument method is not statically named'];
		yield 'method not declared' => [
			'getMissingTemplateFile',
			[],
			'convention method getMissingTemplateFile is not resolvable on ' . NestedConventionControl::class,
		];

		yield 'view formula assigned' => [
			'getPanelTemplateFile',
			[NestedConventionInnerTrait::class => 'samedir-single'],
			'formula samedir-single assigned to ' . NestedConventionInnerTrait::class
				. ' is not applicable to convention method getPanelTemplateFile',
		];

		yield 'assignment without a formula' => [
			'getPanelTemplateFile',
			[NestedConventionInnerTrait::class => ['sharedFallback' => '@shared.latte']],
			'invalid discovery formula assignment for ' . NestedConventionInnerTrait::class,
		];
	}

	/**
	 * @param array<string, string|array<string, string>> $formulas
	 *
	 * @dataProvider provideOpaqueConventions
	 */
	public function testAConventionTheResolverCannotFollowIsOpaque(
		?string $method,
		array $formulas,
		string $reason
	): void
	{
		$discovery = (new DiscoveryResolver(null, $formulas, self::fixturesRoot()))->resolve(
			self::createReflectionProvider()->getClass(NestedConventionControl::class),
			false,
			[],
			[self::conventionEntry($method)],
			[],
		);

		self::assertSame([['reason' => $reason, 'line' => 14]], $discovery->getOpaques());
	}

	public function testAConventionMethodOfATraitATraitUsesResolvesToTheInnerTrait(): void
	{
		$discovery = (new DiscoveryResolver(
			null,
			[NestedConventionInnerTrait::class => 'dirname-lcfirst'],
			self::fixturesRoot(),
		))->resolve(
			self::createReflectionProvider()->getClass(NestedConventionControl::class),
			false,
			[],
			[self::conventionEntry('getPanelTemplateFile')],
			[],
		);

		self::assertSame([], $discovery->getOpaques());
		self::assertSame(
			[[__DIR__ . '/Fixtures/NestedTrait/nestedConventionControl.latte', false, true, CandidatePath::KIND_CONVENTION]],
			self::tuples($discovery->getViewCandidates()['']),
		);
	}

	/**
	 * @return iterable<string, array{array<string, string|array<string, string>>, string}>
	 */
	public static function provideOpaqueViewFormulas(): iterable
	{
		yield 'assignment without a formula' => [
			[FixturePresenterTemplateLocator::class => ['sharedFallback' => '@shared.latte']],
			'invalid discovery formula assignment for ' . FixturePresenterTemplateLocator::class,
		];

		yield 'shared fallback of a formula without one' => [
			[FixturePresenterTemplateLocator::class => ['formula' => 'samedir-single', 'sharedFallback' => '@shared.latte']],
			'formula samedir-single assigned to ' . FixturePresenterTemplateLocator::class . ' does not take a sharedFallback',
		];
	}

	/**
	 * @param array<string, string|array<string, string>> $formulas
	 *
	 * @dataProvider provideOpaqueViewFormulas
	 */
	public function testAPresenterFormulaAssignmentTheResolverCannotUseIsOpaque(array $formulas, string $reason): void
	{
		$discovery = $this->discoveryFor(DiscoveryLocatorPresenter::class, self::MappingLoaderFile, $formulas);

		self::assertSame(['default' => []], $discovery->getViewCandidates());
		self::assertSame([['reason' => $reason, 'line' => null]], $discovery->getOpaques());
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideFailingMappingLoaders(): iterable
	{
		yield 'throwing loader' => [__DIR__ . '/../Fixtures/factory-default-throwing-container-loader.php'];
		yield 'no container and a failing one' => [__DIR__ . '/../Fixtures/presenter-mapping-failing-container-loader.php'];
	}

	/**
	 * @dataProvider provideFailingMappingLoaders
	 */
	public function testALoaderGivingNoPresenterFactoryResolvesNoMapping(string $loader): void
	{
		self::assertNull((new DiscoveryResolver(
			$loader,
			[],
			self::fixturesRoot(),
			null,
			null,
			null,
			new PresenterNamesFactory(self::createReflectionProvider()),
		))->presenterNameOf(DiscoveryVendorPresenter::class));
	}

	public function testNonQualifyingClassHasNullDiscovery(): void
	{
		$facts = $this->walk(self::MappingLoaderFile, self::AssignedFormulas)
			->factsFor(UnrelatedServiceFixture::class);

		self::assertNull($facts->getDiscovery());
	}

	/**
	 * @param list<SetFileEntry> $entries
	 * @return list<CandidatePath>
	 */
	private function resolveControlEntries(array $entries): array
	{
		$resolver = new DiscoveryResolver(self::MappingLoaderFile, self::AssignedFormulas, self::fixturesRoot());
		$discovery = $resolver->resolve(
			self::createReflectionProvider()->getClass(DiscoveryTwoTemplateControl::class),
			false,
			[],
			$entries,
			[],
		);

		return $discovery->getViewCandidates()[''];
	}

	/**
	 * @return SetFileEntry
	 */
	private static function conventionEntry(?string $method): array
	{
		return [
			'kind' => SetFileFact::KIND_CONVENTION,
			'path' => null,
			'certainty' => Certainty::HAPPENS,
			'line' => 14,
			'phase' => MutationFact::PHASE_RENDER,
			'effectiveness' => MutationFact::EFFECTIVE_YES,
			'scope' => 'open',
			'scopeView' => null,
			'conventionMethod' => $method,
			'conventionPath' => null,
			'method' => 'render',
			'chosen' => true,
		];
	}

	/**
	 * @return SetFileEntry
	 */
	private static function controlSetFileEntry(string $file, int $line, string $method, bool $chosen): array
	{
		return [
			'kind' => SetFileFact::KIND_LITERAL,
			'path' => self::fixturesRoot() . '/App/' . $file,
			'certainty' => Certainty::HAPPENS,
			'line' => $line,
			'phase' => MutationFact::PHASE_RENDER,
			'effectiveness' => MutationFact::EFFECTIVE_YES,
			'scope' => 'open',
			'scopeView' => null,
			'conventionMethod' => null,
			'conventionPath' => null,
			'method' => $method,
			'chosen' => $chosen,
		];
	}

	/**
	 * @param array<string, string|array<string, string>> $formulas
	 * @param list<string> $roots
	 */
	private function discoveryFor(
		string $className,
		?string $mappingLoaderFile = self::MappingLoaderFile,
		array $formulas = self::AssignedFormulas,
		array $roots = ['App']
	): DiscoveryFact
	{
		$facts = $this->walk($mappingLoaderFile, $formulas, $roots)->factsFor($className);
		$discovery = $facts->getDiscovery();
		self::assertNotNull($discovery);

		return $discovery;
	}

	/**
	 * @param array<string, string|array<string, string>> $formulas
	 * @param list<string> $roots
	 */
	private function walk(?string $mappingLoaderFile, array $formulas, array $roots = ['App']): RenderFactsAssembler
	{
		$appRoots = [];
		foreach ($roots as $root) {
			$appRoot = realpath(__DIR__ . '/../Fixtures/' . $root);
			self::assertNotFalse($appRoot);
			$appRoots[] = $appRoot;
		}

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			$appRoots,
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(
				$mappingLoaderFile,
				$formulas,
				self::fixturesRoot(),
				null,
				$parser,
				null,
				new PresenterNamesFactory(self::createReflectionProvider()),
				new PropertyDefaults(self::getContainer()->getByType(InitializerExprTypeResolver::class)),
			),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

	private static function fixturesRoot(): string
	{
		$root = realpath(__DIR__ . '/../Fixtures');
		self::assertNotFalse($root);

		return $root;
	}

	/**
	 * @param list<CandidatePath> $candidates
	 * @return list<array{string, bool, bool, string}>
	 */
	private static function tuples(array $candidates): array
	{
		return array_map(
			static fn (CandidatePath $candidate): array => [
				$candidate->getPath(),
				$candidate->exists(),
				$candidate->isChosen(),
				$candidate->getKind(),
			],
			$candidates,
		);
	}

}
