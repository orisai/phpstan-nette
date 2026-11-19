<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Rule\LatteDiscoveryRule;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryDynamicReturnControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnassignedPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnmappedAbstractRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryUnmappedEndpoint;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\FixturePresenterTemplateLocator;
use function getmypid;
use function is_dir;
use function realpath;
use function sys_get_temp_dir;
use function uniqid;

/**
 * @extends RuleTestCase<LatteDiscoveryRule>
 */
final class LatteDiscoveryRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FixtureDir = __DIR__ . '/../Bridge/Fixtures/App';

	private const MappingLoaderFile = __DIR__ . '/../Bridge/Fixtures/presenter-mapping-container-loader.php';

	private const AssignedFormulas = [
		FixturePresenterTemplateLocator::class => 'samedir-single',
	];

	private ?string $cacheDir = null;

	private ?string $guardLoader = self::MappingLoaderFile;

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
		$appRoot = realpath(self::FixtureDir);
		self::assertNotFalse($appRoot);
		$projectRoot = realpath(__DIR__ . '/../Bridge/Fixtures');
		self::assertNotFalse($projectRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$factoryDefault = new TemplateFactoryDefaultResolver(null);
		$discoveryResolver = new DiscoveryResolver(self::MappingLoaderFile, self::AssignedFormulas, $projectRoot);

		return new LatteDiscoveryRule(
			TestGuard::latte(true, false, true, $this->guardLoader),
			new RenderFactsAssembler(
				self::createReflectionProvider(),
				new MethodSummaries($parser),
				[$appRoot],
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

	// Also the counter-pin of the abstract-silence rule below: this base IS abstract, and its own
	// dynamic setFile site is a renderable contribution, so its hole stays reported.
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

	// The walk follows calls into ancestors, so the descendant's own facts carry the BASE's site
	// line - a line number that means nothing in the descendant's file. It anchors at the class
	// declaration instead; the base keeps its own call line (test above).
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

	// The abstract base never runs, and every concrete subclass must implement the abstract
	// convention method: the hole is each subclass's to report.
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

	// The whole view-set is opaque when the presenter name does not reverse-map - the real corpus's
	// second opaque family. Anchored at the class declaration: the hole has no call site.
	public function testUnresolvedPresenterNameIsReportedAtTheClassDeclaration(): void
	{
		$this->analyse(
			[self::FixtureDir . '/DiscoveryUnmappedEndpoint.php'],
			[
				[
					'Template file discovery is opaque.',
					9,
					'presenter name unresolved: no mapping reverse-maps class '
					. DiscoveryUnmappedEndpoint::class . '.',
				],
			],
		);
	}

	// With no templateFactoryContainerLoader configured every presenter reads as unmapped, so the
	// rule stays silent on that one reason - while the cached fact keeps the opaque, which is what
	// holds templateMissing open for the class.
	public function testWithoutAMappingSourceTheUnmappedPresenterOpaqueIsNotReported(): void
	{
		$this->guardLoader = null;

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
					'reason' => DiscoveryResolver::UNRESOLVED_PRESENTER_REASON . DiscoveryUnmappedEndpoint::class,
					'line' => null,
				],
			],
			$discovery->getOpaques(),
		);
	}

	// An abstract class is never the class that runs, so an unresolved hole in ITS discovery is
	// worth reporting only when the class contributes a renderable site of its own. Three pins, not
	// a blanket isAbstract() skip.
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
					'presenter name unresolved: no mapping reverse-maps class '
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

	// The request sets the action and the view after the constructor and the inject methods (ruling 2026-11-19).
	public function testMutationsInTheConstructorAndInjectMethodsAreReportedAsNoOps(): void
	{
		$this->analyse(
			[self::FixtureDir . '/ConstructorViewPresenter.php'],
			[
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

	// A written view exists when its template file does, a written action when it has an action or render method or
	// a template file (ruling 2026-11-19).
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
		]);
	}

	// A template variable or file set up only on paths that redirect or send another response is never used; a
	// response that may be the template makes it possible (ruling 2026-11-19). A response or a payload rendering the
	// template uses it, a write after the redirect is no setup a path runs, a write in startup() serves the actions that render, and a helper two actions call is one finding.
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
				'Template variable $prepared is assigned on paths that send no template.',
				80,
				"Every path of actions 'csv', 'export' running it redirects or sends another response.",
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

		self::assertCount(2, $errors);
		self::assertSame(LatteDiscoveryRule::MUTATION_IDENTIFIER, $errors[0]->getIdentifier());
		self::assertTrue($errors[0]->canBeIgnored(), 'ineffective mutations must stay baselineable');
	}

	// setFile has no too-late window in a full-render flow (Task-2 probe), so even a shutdown-phase
	// setFile stays EFFECTIVE_YES - the uniform model yields no diagnostic here.
	public function testEffectiveMutationsIncludingAShutdownSetFileAreSilent(): void
	{
		$this->analyse([self::FixtureDir . '/SetFilePhasePresenter.php'], []);
	}

	// EFFECTIVE_MAYBE is the conservative state (a helper reachable from both an effective and an
	// ineffective phase) - never an ineffective-mutation diagnostic. Where it has an effect it writes a view with no
	// template file, which is reported.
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

	public function testResolvedVendorFormulaDiscoveryIsSilent(): void
	{
		$this->analyse([self::FixtureDir . '/DiscoveryVendorPresenter.php'], []);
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
		return $this->cacheDir ??= sys_get_temp_dir() . '/latte-discovery-rule-' . getmypid() . '-' . uniqid('', true);
	}

}
