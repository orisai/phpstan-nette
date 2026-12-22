<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Bridges\ApplicationLatte\DefaultTemplate;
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
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Parser\LatteRoutingParser;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\PipelineFactory;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsActionTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsAncestorBasePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsAncestorLeftPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsAncestorRightPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsControlRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsDisagreeingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsDisagreeingPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsDynamicControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsFlashlessPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsFloorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsFullPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsIntersectionUserPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsIntersectionUserTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsMistypedUserPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsMistypedUserTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNarrowedPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNarrowedTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNarrowedUserReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNoUserPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNoUserTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsNullablePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsPresenterRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsShortNamePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsStandaloneControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsTypedControlPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsTypedControlStandalone;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsTypedUserPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsUserReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsUserService;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsVendorDefaultPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\FixtureTemplateTypeContainer;
use function array_keys;
use function array_map;
use function array_values;
use function realpath;
use function sha1;

/**
 * TemplateFactory's injected variables resolved per template: the vendor contract, the template-class resolution ladder
 * and the control axis.
 */
final class FactoryProvidedVarsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const AppFixtureDir = __DIR__ . '/Fixtures/App';

	private const FactoryDefaultLoaderFile = __DIR__ . '/Fixtures/factory-vars-container-loader.php';

	private const WiredLoaderFile = __DIR__ . '/Fixtures/factory-vars-wired-container-loader.php';

	private const TemplateRel = 'page.latte';

	/**
	 * The keys of the vendor DefaultTemplate, typed as it declares them: unwritten keys hold their implicit null on 3.1
	 * and are possibly undefined on 3.2+.
	 */
	public function testVendorDefaultTemplateProvidesTheFactoryVariables(): void
	{
		self::assertSame(
			self::typedDefaultTemplate()
				? [
					'user' => 'Nette\Security\User',
					'baseUrl' => 'string',
					'basePath' => 'string',
					'flashes' => '\stdClass[]',
					'control' => 'Nette\Application\UI\Control',
					'presenter' => 'Nette\Application\IPresenter',
				]
				: [
					'user' => '\Nette\Security\User|null',
					'baseUrl' => 'string|null',
					'basePath' => 'string|null',
					'flashes' => '\stdClass[]',
					'control' => '\Nette\Application\UI\Control|null',
					'presenter' => '\Nette\Application\UI\Presenter|null',
				],
			$this->typesFor([FactoryVarsVendorDefaultPresenter::class]),
		);
	}

	public function testUnwiredUserOfADetachedControlIsNullableOnUntypedDefaultTemplate(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '~3.1.0');

		self::assertSame(
			'\Nette\Security\User|null',
			$this->typesFor([FactoryVarsControlRenderer::class], self::FactoryDefaultLoaderFile)['user'],
		);
	}

	public function testUnwiredUserOfADetachedControlIsUndefinedOnTypedDefaultTemplate(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '>=3.2');
		self::assertArrayNotHasKey(
			'user',
			$this->typesFor([FactoryVarsControlRenderer::class], self::FactoryDefaultLoaderFile),
		);
	}

	public function testWiredUserOfADetachedControlIsNonNullOnTypedDefaultTemplate(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '>=3.2');
		$vars = $this->resolveFor([FactoryVarsControlRenderer::class], self::WiredLoaderFile);

		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty']);
		self::assertSame(
			'\\' . FactoryVarsUserService::class,
			$this->typesFor([FactoryVarsControlRenderer::class], self::WiredLoaderFile)['user'],
		);
	}

	/** A renderer never calling createTemplate() leaves both keys open: null on 3.1, possibly undefined on 3.2+. */
	public function testRendererWithNoCreateTemplatePathLeavesControlAndPresenterOpen(): void
	{
		$vars = $this->resolveFor([FactoryVarsVendorDefaultPresenter::class]);

		foreach (['control', 'presenter'] as $name) {
			self::assertSame(Certainty::MAYBE, $vars[$name]['certainty']);
			self::assertSame(
				self::typedDefaultTemplate()
					? 'the control ' . FactoryVarsVendorDefaultPresenter::class . ' creates its template for is not known'
					: null,
				$vars[$name]['maybe'] ?? null,
			);
		}
	}

	/**
	 * A plain component hands the factory itself: $control is definite and this class, $presenter depends on attachment
	 * and stays open.
	 */
	public function testPlainComponentRendererClaimsItsOwnControlButLeavesItsPresenterOpen(): void
	{
		$vars = $this->resolveFor([FactoryVarsControlRenderer::class]);
		$types = $this->typesFor([FactoryVarsControlRenderer::class]);

		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
		self::assertSame('\\' . FactoryVarsControlRenderer::class, $types['control']);
		self::assertSame(Certainty::MAYBE, $vars['presenter']['certainty']);
		if (self::typedDefaultTemplate()) {
			self::assertSame('Nette\Application\IPresenter', $types['presenter']);
			self::assertSame(
				'the template factory sets it only while ' . FactoryVarsControlRenderer::class
					. ' is attached to a presenter',
				$vars['presenter']['maybe'] ?? null,
			);

			return;
		}

		self::assertSame('\Nette\Application\UI\Presenter|null', $types['presenter']);
		self::assertArrayNotHasKey('maybe', $vars['presenter']);
	}

	/** A presenter handing the factory itself is a definite $presenter refined to its own class. */
	public function testPresenterRendererProvidesItselfAsThePresenter(): void
	{
		$vars = $this->resolveFor([FactoryVarsPresenterRenderer::class]);

		self::assertSame(Certainty::HAPPENS, $vars['presenter']['certainty']);
		self::assertSame(
			'\\' . FactoryVarsPresenterRenderer::class,
			$this->typesFor([FactoryVarsPresenterRenderer::class])['presenter'],
		);
	}

	/**
	 * Without a control passed, both variables of the control axis exist as null and stay maybe-defined, never refined.
	 */
	public function testStandaloneFactoryRendererProvidesTheControlAxisAsNull(): void
	{
		$vars = $this->resolveFor([FactoryVarsStandaloneControl::class]);
		$types = $this->typesFor([FactoryVarsStandaloneControl::class]);

		if (self::typedDefaultTemplate()) {
			self::assertArrayNotHasKey('presenter', $vars);
			self::assertArrayNotHasKey('control', $vars);

			return;
		}

		self::assertSame(Certainty::MAYBE, $vars['presenter']['certainty']);
		self::assertSame('\Nette\Application\UI\Presenter|null', $types['presenter']);
		self::assertSame(Certainty::MAYBE, $vars['control']['certainty']);
		self::assertSame('\Nette\Application\UI\Control|null', $types['control']);
	}

	/**
	 * A component creating templates both ways claims neither key: $control is null on 3.1 and possibly undefined on
	 * 3.2+.
	 */
	public function testRendererCreatingTemplatesBothWaysClaimsNothingFromTheControlAxis(): void
	{
		$vars = $this->resolveFor([FactoryVarsDisagreeingControl::class]);

		self::assertSame(['user', 'baseUrl', 'basePath', 'flashes', 'control', 'presenter'], array_keys($vars));
		self::assertSame(Certainty::MAYBE, $vars['control']['certainty']);
		self::assertSame(
			self::typedDefaultTemplate()
				? 'the control ' . FactoryVarsDisagreeingControl::class . ' creates its template for is not known'
				: null,
			$vars['control']['maybe'] ?? null,
		);
	}

	/** A presenter whose factory argument is unknown claims neither key. */
	public function testDisagreeingPresenterRendererClaimsNeitherControlAxisKey(): void
	{
		$vars = $this->resolveFor([FactoryVarsDisagreeingPresenter::class]);

		self::assertSame(Certainty::MAYBE, $vars['presenter']['certainty']);
		self::assertSame(Certainty::MAYBE, $vars['control']['certainty']);
	}

	/**
	 * A natively typed property without a default the factory does not write is still a variable of the template, with
	 * its declared type.
	 */
	public function testTypedControlAxisPropertiesAreTheContractWhenNoControlIsPassed(): void
	{
		$vars = $this->resolveFor([FactoryVarsTypedControlStandalone::class]);

		self::assertSame(Certainty::HAPPENS, $vars['presenter']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
	}

	/**
	 * The same typed properties are written by the factory once a control is passed; a nullable native type is not
	 * refined.
	 */
	public function testTypedControlAxisPropertiesAreProvidedOnceAControlIsPassed(): void
	{
		$vars = $this->resolveFor([FactoryVarsTypedControlPresenter::class]);

		self::assertSame(Certainty::HAPPENS, $vars['presenter']['certainty']);
		self::assertSame('Nette\Application\UI\Presenter|null', $vars['presenter']['type']);
		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
		self::assertSame('Nette\Application\UI\Control|null', $vars['control']['type']);
	}

	/** On a presenter renderer $control is the presenter too, refined to the renderer's own class. */
	public function testPresenterRendererProvidesItselfAsTheControlAsWell(): void
	{
		$vars = $this->resolveFor([FactoryVarsPresenterRenderer::class]);

		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
		self::assertSame(
			'\\' . FactoryVarsPresenterRenderer::class,
			$this->typesFor([FactoryVarsPresenterRenderer::class])['control'],
		);
	}

	/** What the resolved template class declares is the contract, with the declared types. */
	public function testTemplateClassNotDeclaringAPropertyNeverProvidesThatVariable(): void
	{
		self::assertSame(
			[
				'baseUrl' => 'string',
				'basePath' => 'string',
				'flashes' => 'array<\\stdClass>',
			],
			$this->typesFor([FactoryVarsNoUserPresenter::class]),
		);
	}

	/**
	 * A renderer naming no template class, without a factory read, reads Nette's DefaultTemplate, never the bare
	 * Template interface.
	 */
	public function testFloorWithoutATemplateFactoryIsNettesDefaultTemplate(): void
	{
		$vars = $this->resolveFor([FactoryVarsFloorPresenter::class]);

		self::assertSame([DefaultTemplate::class], $this->classesFor([FactoryVarsFloorPresenter::class]));
		self::assertSame(['user', 'baseUrl', 'basePath', 'flashes', 'control', 'presenter'], array_keys($vars));
		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['presenter']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['flashes']['certainty']);
		self::assertSame(
			'\\' . FactoryVarsFloorPresenter::class,
			$this->typesFor([FactoryVarsFloorPresenter::class])['presenter'],
		);
	}

	/**
	 * The configured TemplateFactory's default template class supplies the properties; all six keys, the control axis
	 * included.
	 */
	public function testFactoryDefaultRungSuppliesTheTemplateClass(): void
	{
		$vars = $this->resolveFor([FactoryVarsFloorPresenter::class], self::FactoryDefaultLoaderFile);

		self::assertSame(
			['user', 'baseUrl', 'basePath', 'flashes', 'control', 'presenter'],
			array_keys($vars),
		);
		self::assertSame(FactoryVarsTemplateReplica::class, $vars['user']['class']);
	}

	public function testDeclaredTypeComesFromTheResolvedTemplateClass(): void
	{
		self::assertSame(
			['user' => '\\' . FactoryVarsNarrowedUserReplica::class],
			$this->typesFor([FactoryVarsNarrowedPresenter::class]),
		);
	}

	/** An imported short docblock name is qualified against the template class's own file. */
	public function testShortDocblockNameIsQualified(): void
	{
		self::assertSame(
			['user' => '\\' . FactoryVarsUserReplica::class],
			$this->typesFor([FactoryVarsShortNamePresenter::class]),
		);
	}

	/** $flashes of a typed template class is the contract whether or not it has a default. */
	public function testFlashesOfATypedTemplateClassIsTheContract(): void
	{
		self::assertSame(
			Certainty::HAPPENS,
			$this->resolveFor([FactoryVarsFullPresenter::class])['flashes']['certainty'],
		);
		self::assertSame(
			Certainty::HAPPENS,
			$this->resolveFor([FactoryVarsFlashlessPresenter::class])['flashes']['certainty'],
		);
		self::assertSame(
			['flashes' => 'array<\\stdClass>'],
			$this->typesFor([FactoryVarsFlashlessPresenter::class]),
		);
	}

	/**
	 * With both optional TemplateFactory dependencies wired, all four variables are definite and $user is of the wired
	 * object's class.
	 */
	public function testWiredContainerMakesTheFactoryVariablesDefinitelyAvailable(): void
	{
		$vars = $this->resolveFor([FactoryVarsVendorDefaultPresenter::class], self::WiredLoaderFile);

		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['baseUrl']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['basePath']['certainty']);
		self::assertSame(
			[
				'user' => '\\' . FactoryVarsUserService::class,
				'baseUrl' => 'string',
				'basePath' => 'string',
				'flashes' => '\stdClass[]',
				'control' => self::typedDefaultTemplate()
					? 'Nette\Application\UI\Control'
					: '\Nette\Application\UI\Control|null',
				'presenter' => self::typedDefaultTemplate()
					? 'Nette\Application\IPresenter'
					: '\Nette\Application\UI\Presenter|null',
			],
			$this->typesFor([FactoryVarsVendorDefaultPresenter::class], self::WiredLoaderFile),
		);
	}

	/**
	 * The wired class replaces the declared one only where the declaration admits it; availability stays definite
	 * either way.
	 */
	public function testWiredUserRefinesOnlyASupertypeDeclaration(): void
	{
		$vars = $this->resolveFor([FactoryVarsFullPresenter::class], self::WiredLoaderFile);

		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty']);
		self::assertSame('\\' . FactoryVarsUserReplica::class, $vars['user']['type']);
	}

	/** Without a container loader availability is conservative: null on 3.1, possibly undefined on 3.2+. */
	public function testAbsentContainerKeepsTheContainerBackedVariablesConservative(): void
	{
		$vars = $this->resolveFor([FactoryVarsVendorDefaultPresenter::class]);

		foreach (['user' => 'Nette\Security\User', 'baseUrl' => 'Nette\Http\IRequest', 'basePath' => 'Nette\Http\IRequest'] as $name => $wired) {
			self::assertSame(Certainty::MAYBE, $vars[$name]['certainty']);
			self::assertSame(
				self::typedDefaultTemplate()
					? 'the template factory sets it only where the container wires ' . $wired
						. ', not known without orisai.nette.latte.templateFactoryContainerLoader'
					: null,
				$vars[$name]['maybe'] ?? null,
			);
		}
	}

	/**
	 * A typed property without a default that an unwired dependency leaves unwritten is defined, with its declared
	 * type.
	 */
	public function testTypedPropertyWithNoDefaultIsTheContractWhenUnwired(): void
	{
		self::assertSame(
			Certainty::HAPPENS,
			$this->resolveFor(
				[FactoryVarsTypedUserPresenter::class],
				self::FactoryDefaultLoaderFile,
			)['user']['certainty'],
		);
	}

	public function testTypedPropertyWithNoDefaultIsProvidedOnceTheDependencyIsWired(): void
	{
		$vars = $this->resolveFor([FactoryVarsTypedUserPresenter::class], self::WiredLoaderFile);

		self::assertArrayHasKey('user', $vars);
		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty']);
	}

	/** A wired value the typed property cannot hold never initializes it, so the declared type stands. */
	public function testTypedPropertyTheWiredValueDoesNotFitKeepsTheDeclaredType(): void
	{
		$vars = $this->resolveFor([FactoryVarsMistypedUserPresenter::class], self::WiredLoaderFile);

		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty']);
		self::assertSame(FactoryVarsMistypedUserTemplateReplica::class, $vars['user']['class']);
		self::assertSame('\\' . FactoryVarsUserReplica::class, $vars['user']['type']);
	}

	/** A container wiring neither dependency lands on the conservative answer, distinct from the wired one. */
	public function testContainerWiringNeitherDependencyKeepsThemConservative(): void
	{
		$vars = $this->resolveFor([FactoryVarsVendorDefaultPresenter::class], self::FactoryDefaultLoaderFile);
		$types = $this->typesFor([FactoryVarsVendorDefaultPresenter::class], self::FactoryDefaultLoaderFile);

		if (self::typedDefaultTemplate()) {
			self::assertSame(
				[
					'flashes' => '\stdClass[]',
					'control' => 'Nette\Application\UI\Control',
					'presenter' => 'Nette\Application\IPresenter',
				],
				$types,
			);

			return;
		}

		self::assertSame(Certainty::MAYBE, $vars['user']['certainty']);
		self::assertSame(Certainty::MAYBE, $vars['baseUrl']['certainty']);
		self::assertSame(
			[
				'user' => '\Nette\Security\User|null',
				'baseUrl' => 'string|null',
				'basePath' => 'string|null',
				'flashes' => '\stdClass[]',
				'control' => '\Nette\Application\UI\Control|null',
				'presenter' => '\Nette\Application\UI\Presenter|null',
			],
			$types,
		);
	}

	/**
	 * A dynamic convention hook resolves no class, so nothing is claimed and the dynamic marker never reaches a
	 * class-name channel.
	 */
	public function testDynamicTemplateClassProvidesNothing(): void
	{
		self::assertSame([], $this->typesFor([FactoryVarsDynamicControl::class]));
		self::assertSame([], $this->classesFor([FactoryVarsDynamicControl::class]));
	}

	public function testTemplateWithNoStoreRecordProvidesNothing(): void
	{
		self::assertSame([], $this->typesFor([]));
	}

	public function testDisabledFlagProvidesNothing(): void
	{
		self::assertSame([], $this->typesFor([FactoryVarsVendorDefaultPresenter::class], null, false));
	}

	public function testMultiRendererKeepsAVariableOneRendererLacksAsPossiblyUndefined(): void
	{
		$renderers = [FactoryVarsVendorDefaultPresenter::class, FactoryVarsNoUserPresenter::class];
		$vars = $this->resolveFor($renderers);

		self::assertSame('mixed', $vars['flashes']['type']);
		self::assertArrayNotHasKey('maybe', $vars['flashes']);
		self::assertSame(
			'the template class ' . FactoryVarsNoUserTemplateReplica::class . ' of ' . FactoryVarsNoUserPresenter::class
				. ' does not declare it',
			$vars['user']['maybe'] ?? null,
		);
	}

	/** Two renderers declaring the same key with unrelated classes widen it to mixed. */
	public function testMultiRendererWidensDisagreeingTypes(): void
	{
		$vars = $this->resolveFor([FactoryVarsFullPresenter::class, FactoryVarsNarrowedPresenter::class]);

		self::assertSame('mixed', $vars['user']['type']);
		self::assertSame(
			FactoryVarsNarrowedTemplateReplica::class . '+' . FactoryVarsTemplateReplica::class,
			$vars['user']['class'],
		);
	}

	/** A template rendered by several presenters widens $presenter to their deepest common class. */
	public function testMultiRendererPresenterWidensToTheDeepestCommonAncestor(): void
	{
		$renderers = [
			FactoryVarsAncestorLeftPresenter::class,
			FactoryVarsAncestorRightPresenter::class,
		];

		self::assertSame(
			'\\' . FactoryVarsAncestorBasePresenter::class,
			$this->typesFor($renderers)['presenter'],
		);
	}

	/** $control of a multi-renderer template widens to the renderers' deepest common class, as $presenter does. */
	public function testMultiRendererControlWidensToTheDeepestCommonAncestor(): void
	{
		$renderers = [
			FactoryVarsAncestorLeftPresenter::class,
			FactoryVarsAncestorRightPresenter::class,
		];

		self::assertSame(
			'\\' . FactoryVarsAncestorBasePresenter::class,
			$this->typesFor($renderers)['control'],
		);
	}

	public function testWidenedControlAxisStaysDefinitelyPresent(): void
	{
		$vars = $this->resolveFor([
			FactoryVarsAncestorLeftPresenter::class,
			FactoryVarsAncestorRightPresenter::class,
		]);

		self::assertSame(Certainty::HAPPENS, $vars['presenter']['certainty']);
		self::assertSame(Certainty::HAPPENS, $vars['control']['certainty']);
	}

	public function testOneUnresolvableRendererLeavesTheOthersVariablesPossiblyUndefined(): void
	{
		$vars = $this->resolveFor([FactoryVarsVendorDefaultPresenter::class, FactoryVarsDynamicControl::class]);

		self::assertNotSame([], $vars);
		foreach ($vars as $entry) {
			self::assertSame(
				'the template class of ' . FactoryVarsDynamicControl::class . ' is not known',
				$entry['maybe'] ?? null,
			);
		}
	}

	public function testTemplateClassesForNamesTheResolvedClasses(): void
	{
		$dir = $this->scratchDir();

		try {
			self::assertSame(
				[FactoryVarsNoUserTemplateReplica::class, FactoryVarsTemplateReplica::class],
				$this->source($dir, [FactoryVarsFullPresenter::class, FactoryVarsNoUserPresenter::class])
					->templateClassesFor(self::TemplateRel),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * The root context of a store-linked template carries the factory variables, labelled with the declaring class.
	 *
	 * @group latte2
	 */
	public function testContextResolverCarriesTheFactoryVariables(): void
	{
		$dir = $this->corpus([self::TemplateRel => "<p>body</p>\n"]);

		try {
			$context = $this->context($dir, [FactoryVarsVendorDefaultPresenter::class]);

			self::assertSame(
				self::typedDefaultTemplate()
					? [
						'basePath' => 'string',
						'baseUrl' => 'string',
						'control' => 'Nette\Application\UI\Control',
						'flashes' => '\stdClass[]',
						'presenter' => 'Nette\Application\IPresenter',
						'user' => 'Nette\Security\User',
					]
					: [
						'basePath' => 'string|null',
						'baseUrl' => 'string|null',
						'control' => '\Nette\Application\UI\Control|null',
						'flashes' => '\stdClass[]',
						'presenter' => '\Nette\Application\UI\Presenter|null',
						'user' => '\Nette\Security\User|null',
					],
				$context->getVars(),
			);
			$factory = 'factory:' . DefaultTemplate::class;
			self::assertSame(
				[
					'user' => $factory,
					'baseUrl' => $factory,
					'basePath' => $factory,
					'flashes' => $factory,
					'control' => $factory,
					'presenter' => $factory,
				],
				$context->getProvenance(),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testOwnDeclarationWinsOverTheFactoryType(): void
	{
		$dir = $this->corpus([
			self::TemplateRel => '{varType ' . FactoryVarsUserReplica::class . " \$user}\nbody\n",
		]);

		try {
			$vars = $this->context($dir, [FactoryVarsVendorDefaultPresenter::class])->getVars();

			self::assertSame(FactoryVarsUserReplica::class, $vars['user']);
			self::assertSame(self::typedDefaultTemplate() ? 'string' : 'string|null', $vars['baseUrl']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * An included file inherits the factory variables from its includer's context, as Latte 2 hands it the includer's
	 * params.
	 *
	 * @group latte2
	 */
	public function testIncludedPartialInheritsTheFactoryVariables(): void
	{
		$dir = $this->corpus([
			self::TemplateRel => "{include 'partial.latte'}\n",
			'partial.latte' => "body\n",
		]);

		try {
			$context = $this->context($dir, [FactoryVarsVendorDefaultPresenter::class], 'partial.latte');

			self::assertSame('\stdClass[]', $context->getVars()['flashes']);
			if (!self::typedDefaultTemplate()) {
				self::assertSame('\Nette\Security\User|null', $context->getVars()['user']);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A partial of several renderers has $control and $presenter of their common class, captured by the include sites or
	 * not, and knows each class.
	 */
	public function testARendererVariableOfSeveralIncludersIsOfTheirCommonClass(): void
	{
		$dir = $this->corpus([
			'a.latte' => "{include 'p.latte'}\n",
			'b.latte' => "{include 'p.latte'}\n",
			'p.latte' => "{block content}x{/block}\n",
		]);

		try {
			$records = [
				'a.latte' => FactoryVarsAncestorLeftPresenter::class,
				'b.latte' => FactoryVarsAncestorRightPresenter::class,
			];
			$store = $this->storeWithRecords($dir, $records);
			$plain = $this->resolver($dir, $this->index($dir, [], $store), $this->source($dir, [], null, true, $store));

			$siteStore = new SiteScopeStore($dir . '/sitescope');
			SiteScopeStore::bootstrap($dir . '/sitescope', ['a.latte', 'b.latte', 'p.latte']);
			$entries = [];
			foreach ($records as $rel => $class) {
				self::assertSame('\\' . $class, $plain->contextFor($rel)->getVars()['control']);
				$entries[SiteScopeStore::key($rel, 1, 'p.latte')] = [
					'sha' => sha1(FileSystem::read($dir . '/templates/' . $rel)),
					'vars' => ['control' => $class, 'presenter' => $class],
					'args' => [],
				];
			}

			$siteStore->replaceForIncluders(['a.latte', 'b.latte'], $entries);

			$resolver = new ContextResolver(
				$this->index($dir, [], $store),
				$this->universe($dir),
				new CapturedOverlay($siteStore, true),
				false,
				$this->source($dir, [], null, true, $store),
			);
			$classes = [FactoryVarsAncestorLeftPresenter::class, FactoryVarsAncestorRightPresenter::class];
			foreach ([$plain, $resolver] as $contexts) {
				$context = $contexts->contextFor('p.latte');
				self::assertSame('\\' . FactoryVarsAncestorBasePresenter::class, $context->getVars()['control']);
				self::assertSame('\\' . FactoryVarsAncestorBasePresenter::class, $context->getVars()['presenter']);
				self::assertSame(['control' => $classes, 'presenter' => $classes], $context->getRenderers());
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * $control and $presenter cross an include edge as $user does.
	 *
	 * @group latte2
	 */
	public function testIncludedPartialInheritsTheControlAxisVariables(): void
	{
		$dir = $this->corpus([
			self::TemplateRel => "{include 'partial.latte'}\n",
			'partial.latte' => "body\n",
		]);

		try {
			$includer = $this->context($dir, [FactoryVarsPresenterRenderer::class])->getVars();
			self::assertArrayHasKey('presenter', $includer);
			self::assertArrayHasKey('control', $includer);

			$vars = $this->context($dir, [FactoryVarsPresenterRenderer::class], 'partial.latte')->getVars();

			self::assertSame($includer['presenter'], $vars['presenter']);
			self::assertSame($includer['control'], $vars['control']);
			self::assertSame('\stdClass[]', $vars['flashes']);
			if (!self::typedDefaultTemplate()) {
				self::assertSame('\Nette\Security\User|null', $vars['user']);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * The routing parser refs the factory-provided template class, so a property change of it re-analyses the template
	 * on a warm run.
	 *
	 * @group latte2
	 */
	public function testRoutingParserRefsTheFactoryProvidedTemplateClass(): void
	{
		$dir = $this->corpus([self::TemplateRel => "<p>body</p>\n"]);

		try {
			$stmts = $this->parse($dir, [FactoryVarsVendorDefaultPresenter::class]);

			self::assertTrue(
				$this->refsClass($stmts, DefaultTemplate::class),
				'the resolved template class must ride the templateType ref channel',
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @group latte2
	 */
	public function testResolverWithoutTheSourceIsUnchanged(): void
	{
		$dir = $this->corpus([self::TemplateRel => "body\n"]);

		try {
			$index = $this->index($dir, [FactoryVarsVendorDefaultPresenter::class]);

			self::assertEquals(
				$this->resolver($dir, $index, null)->contextFor(self::TemplateRel),
				(new ContextResolver(
					$index,
					$this->universe($dir),
					$this->capturedOverlay($dir),
				))->contextFor(self::TemplateRel),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testARecordOfAClassThatDoesNotRenderProvidesNothing(): void
	{
		$dir = $this->scratchDir();

		try {
			$source = $this->source($dir, ['Absent\\Renderer']);

			self::assertSame([], $source->typesFor(self::TemplateRel));
			self::assertNull($source->declaredVariablesOf('Absent\\Renderer'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A possibly written untyped property already admitting null or anything keeps its type. */
	public function testAPossiblyWrittenPropertyAdmittingNullIsNotWidenedAgain(): void
	{
		self::assertSame(
			['baseUrl' => 'mixed', 'basePath' => 'string|null'],
			$this->typesFor([FactoryVarsNullablePresenter::class]),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAWiredValueFitsAnIntersectionTypedProperty(): void
	{
		$vars = $this->resolveFor([FactoryVarsIntersectionUserPresenter::class], self::WiredLoaderFile);

		self::assertSame(Certainty::HAPPENS, $vars['user']['certainty'] ?? null);
		self::assertSame(FactoryVarsIntersectionUserTemplateReplica::class, $vars['user']['class']);
	}

	/** A presenter with a template class of one of its actions creates the configured class for the others. */
	public function testAnActionTemplateClassLeavesThePresenterOnTheConfiguredClass(): void
	{
		self::assertSame([DefaultTemplate::class], $this->classesFor([FactoryVarsActionTemplatePresenter::class]));
	}

	/**
	 * @param list<string> $rendererClasses
	 * @return array<string, string>
	 */
	private function typesFor(array $rendererClasses, ?string $loaderFile = null, bool $enabled = true): array
	{
		$dir = $this->scratchDir();

		try {
			return $this->source($dir, $rendererClasses, $loaderFile, $enabled)->typesFor(self::TemplateRel);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @param list<string> $rendererClasses
	 * @return array<Stmt>
	 */
	private function parse(string $dir, array $rendererClasses): array
	{
		$root = $dir . '/templates';
		$contextResolver = $this->resolver($dir, $this->index($dir, $rendererClasses), null);

		return (new LatteRoutingParser(
			$this->createMock(Parser::class),
			TestAdapter::accessor(),
			PipelineFactory::create($root, null, false),
			$contextResolver,
			PipelineFactory::createIncludeContractChecker($root, $contextResolver, null, false),
			PipelineFactory::createDeclarationConsistencyChecker($root),
			PipelineFactory::createTemplateEdgeIndex($root),
			PipelineFactory::createSiteScopeStore($root),
			PipelineFactory::createRichAttributeDecorator(),
			$root,
			true,
			false,
			null,
			$this->source($dir, $rendererClasses),
		))->parseFile($root . '/' . self::TemplateRel);
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function refsClass(array $stmts, string $className): bool
	{
		foreach ((new NodeFinder())->findInstanceOf($stmts, StaticCall::class) as $call) {
			if (
				!$call->class instanceof Name
				|| $call->class->toString() !== Helpers::class
				|| !$call->name instanceof Identifier
				|| $call->name->toString() !== 'analyzed'
				|| !isset($call->args[0])
				|| !$call->args[0] instanceof Arg
				|| !$call->args[0]->value instanceof ClassConstFetch
				|| !$call->args[0]->value->class instanceof Name
			) {
				continue;
			}

			if ($call->args[0]->value->class->toString() === $className) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $rendererClasses
	 * @return list<string>
	 */
	private function classesFor(array $rendererClasses, ?string $loaderFile = null): array
	{
		$dir = $this->scratchDir();

		try {
			return $this->source($dir, $rendererClasses, $loaderFile)->templateClassesFor(self::TemplateRel);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @param list<string> $rendererClasses
	 * @return array<string, array{certainty: string, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function resolveFor(array $rendererClasses, ?string $loaderFile = null): array
	{
		$dir = $this->scratchDir();

		try {
			return $this->source($dir, $rendererClasses, $loaderFile)->resolveFor(self::TemplateRel);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @param list<string> $rendererClasses
	 */
	private function context(string $dir, array $rendererClasses, string $rel = self::TemplateRel): TemplateContext
	{
		$index = $this->index($dir, $rendererClasses);

		return $this->resolver($dir, $index, $this->source($dir, $rendererClasses))->contextFor($rel);
	}

	/**
	 * @param list<string> $rendererClasses
	 */
	private function index(string $dir, array $rendererClasses, ?DiscoveryStore $store = null): TemplateEdgeIndex
	{
		return new TemplateEdgeIndex(
			$this->universe($dir),
			TestAdapter::accessor(),
			null,
			$store ?? $this->store($dir, $rendererClasses),
			true,
		);
	}

	private function resolver(string $dir, TemplateEdgeIndex $index, ?FactoryProvidedVars $source): ContextResolver
	{
		return new ContextResolver(
			$index,
			$this->universe($dir),
			$this->capturedOverlay($dir),
			false,
			$source,
		);
	}

	/**
	 * @param list<string> $rendererClasses
	 */
	private function source(
		string $dir,
		array $rendererClasses,
		?string $loaderFile = null,
		bool $enabled = true,
		?DiscoveryStore $store = null
	): FactoryProvidedVars
	{
		// ONE resolver instance for both consumers, exactly like the container wiring: the
		// factory-default rung and the wiring read must come off the same single container load.
		$templateFactoryDefault = new TemplateFactoryDefaultResolver($loaderFile);

		return new FactoryProvidedVars(
			new FixtureTemplateTypeContainer(
				$this->recordSource($dir, $templateFactoryDefault),
				new PairingJudge(self::createReflectionProvider()),
				self::createReflectionProvider(),
			),
			$store ?? $this->store($dir, $rendererClasses),
			$templateFactoryDefault,
			$enabled,
		);
	}

	/**
	 * @param array<string, string> $rendererByTemplate
	 */
	private function storeWithRecords(string $dir, array $rendererByTemplate): DiscoveryStore
	{
		$store = new DiscoveryStore($dir . '/store');
		$records = [];
		foreach ($rendererByTemplate as $rel => $className) {
			$records[$rel] = [
				[
					'class' => $className,
					'view' => 'default',
					'kind' => CandidatePath::KIND_FORMULA,
					'certainty' => Certainty::HAPPENS,
				],
			];
		}

		$store->replaceWith($records, array_values($rendererByTemplate), []);

		return $store;
	}

	/**
	 * @param list<string> $rendererClasses
	 */
	private function store(string $dir, array $rendererClasses): DiscoveryStore
	{
		$store = new DiscoveryStore($dir . '/store');
		$store->replaceWith(
			$rendererClasses === []
				? []
				: [
					self::TemplateRel => array_map(
						static fn (string $className): array => [
							'class' => $className,
							'view' => 'default',
							'kind' => CandidatePath::KIND_FORMULA,
							'certainty' => Certainty::HAPPENS,
						],
						$rendererClasses,
					),
				],
			$rendererClasses,
			[],
		);

		return $store;
	}

	private function recordSource(
		string $dir,
		TemplateFactoryDefaultResolver $templateFactoryDefault
	): DiscoveryRecordSource
	{
		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$appRoot = realpath(self::AppFixtureDir);
		self::assertNotFalse($appRoot);

		$discoveryResolver = new DiscoveryResolver(null, [], $appRoot);

		return new DiscoveryRecordSource(
			new PhpFactsCache(
				new LatteAnalysisCache($dir . '/cache'),
				$templateFactoryDefault,
				$discoveryResolver,
				[],
			),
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

	/**
	 * @param array<string, string> $templates
	 */
	private function corpus(array $templates): string
	{
		$dir = $this->scratchDir();
		foreach ($templates as $basename => $source) {
			FileSystem::write($dir . '/templates/' . $basename, $source);
		}

		return $dir;
	}

	private function capturedOverlay(string $dir): CapturedOverlay
	{
		return new CapturedOverlay(new SiteScopeStore($dir . '/__absent_sitescope_store__'), true);
	}

	private function universe(string $dir): LatteUniverse
	{
		return new LatteUniverse([$dir . '/templates'], $dir . '/templates');
	}

	private static function typedDefaultTemplate(): bool
	{
		return InstalledVersionsGuard::satisfies('nette/application', '>=3.2');
	}

	private function scratchDir(): string
	{
		return TempDirectory::path('latte-factory-vars');
	}

}
